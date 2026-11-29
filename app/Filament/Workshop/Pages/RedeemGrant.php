<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Pages;

use App\Actions\Access\RedeemGrantCode;
use App\Actions\Vehicles\FindVehicle as FindVehicleAction;
use App\Exceptions\DomainException;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use App\Models\VehicleAccessGrant;
use App\Models\Workshop;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Egasi bergan 6 xonali kod bilan 24 soatlik tarixni ko'rish ruxsatini olish (FR-6.2).
 *
 * @property-read Schema $form
 */
final class RedeemGrant extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-key';

    public static function getNavigationGroup(): string
    {
        return __('Ish');
    }

    protected static ?int $navigationSort = 5;

    public static function getNavigationLabel(): string
    {
        return __('Ruxsat kodi');
    }

    public function getTitle(): string
    {
        return __('Ruxsat kodini kiritish');
    }

    protected static ?string $slug = 'redeem-grant';

    private const MAX_ATTEMPTS = 5;

    private const DECAY_SECONDS = 600;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $vin = request()->query('vin');

        $this->form->fill([
            'vehicle' => is_string($vin) ? $vin : null,
        ]);
    }

    public function getSubheading(): string
    {
        return __('Egasi AvtoPasport ilovasida "Ustaga ruxsat berish" tugmasini bosadi va 6 xonali kodni aytadi. Kod 10 daqiqa amal qiladi, ruxsat esa 24 soat.');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make()
                    ->schema([
                        TextInput::make('vehicle')
                            ->label(__('VIN yoki davlat raqami'))
                            ->required()
                            ->maxLength(32)
                            ->extraInputAttributes(['style' => 'text-transform: uppercase; font-family: ui-monospace, monospace; letter-spacing: .08em;'])
                            ->placeholder('XWBJA69V9KA123456'),
                        OneTimeCodeInput::make('code')
                            ->label(__('6 xonali kod'))
                            ->length(6)
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('redeem')
                ->footer([
                    Actions::make([
                        Action::make('redeem')
                            ->label(__('Ruxsat olish'))
                            ->icon('heroicon-o-lock-open')
                            ->submit('redeem'),
                    ])->fullWidth(),
                ]),
        ]);
    }

    public function redeem(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $workshop = Filament::getTenant();

        abort_unless($workshop instanceof Workshop && $user->roleIn($workshop) !== null, 403);

        $data = $this->form->getState();

        $key = 'grant-redeem:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);

            Notification::make()
                ->danger()
                ->title(__("Urinishlar ko'p"))
                ->body(__(":minutes daqiqadan keyin qayta urinib ko'ring.", ['minutes' => $minutes]))
                ->send();

            return;
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        $grant = DomainGuard::attempt(static function () use ($data, $user, $workshop): VehicleAccessGrant {
            $vehicle = app(FindVehicleAction::class)->handle((string) $data['vehicle']);

            if ($vehicle === null) {
                throw new DomainException(__('Bu VIN yoki raqam bilan mashina topilmadi.'));
            }

            return app(RedeemGrantCode::class)->handle($user, $workshop, $vehicle, (string) $data['code']);
        });

        if ($grant === null) {
            $this->form->fill([...$data, 'code' => null]);

            return;
        }

        RateLimiter::clear($key);

        $vehicle = $grant->vehicle()->firstOrFail();

        Notification::make()
            ->success()
            ->title(__('Ruxsat berildi'))
            ->body(__(':vehicle tarixini :until gacha ko\'rishingiz mumkin.', [
                'vehicle' => $vehicle->brand.' '.$vehicle->model,
                'until' => $grant->expires_at?->format('d.m.Y H:i') ?? __('24 soat'),
            ]))
            ->send();

        $this->redirect(FindVehicle::getUrl(['q' => $vehicle->vin]), navigate: true);
    }
}
