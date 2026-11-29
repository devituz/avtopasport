<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Pages;

use App\Actions\Vehicles\FindVehicle as FindVehicleAction;
use App\Actions\Vehicles\RegisterVehicle;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Support\DomainGuard;
use App\Filament\Workshop\Support\VehicleHistory;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Rules\LicensePlate;
use App\Support\PlateNormalizer;
use App\Support\VinValidator;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * Usta telefonda: VIN / davlat raqami / QR (html5-qrcode) bo'yicha mashinani topish.
 * Natija: qisqa ma'lumot (FR-6.1); tarix faqat joriy ustaxona uchun VehiclePolicy::viewHistoryIn bo'lsa.
 *
 * @property-read Vehicle|null $vehicle
 * @property-read bool $canViewHistory
 * @property-read Collection<int, ServiceVisit> $history
 * @property-read Collection<int, ServiceVisit> $ownHistory
 */
final class FindVehicle extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-qr-code';

    public static function getNavigationGroup(): string
    {
        return __('Ish');
    }

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Mashinani topish');
    }

    public function getTitle(): string
    {
        return __('Mashinani topish');
    }

    protected static ?string $slug = 'find-vehicle';

    protected string $view = 'filament.workshop.pages.find-vehicle';

    private const SEARCHES_PER_MINUTE = 30;

    /** O'zbekcha matn (testlar uchun); foydalanuvchiga `__()` orqali tarjimada ko'rsatiladi. */
    public const VIN_TAKEN_MESSAGE = 'Bu VIN band — bu mashinaning pasporti platformada allaqachon mavjud. Uni yuqoridagi qidiruv orqali toping.';

    /** QR stikerdagi havola: /v/{public_id} (ULID). */
    private const QR_PATTERN = '~/v/([0-9A-HJKMNP-TV-Z]{26})(?:[/?#]|$)~i';

    #[Url(as: 'q', except: '')]
    public string $q = '';

    #[Locked]
    public ?string $vehiclePublicId = null;

    #[Locked]
    public bool $searched = false;

    public function mount(): void
    {
        if (trim($this->q) !== '') {
            $this->search();
        }
    }

    public function search(): void
    {
        /** @var User $user */
        $user = Auth::user();

        $this->vehiclePublicId = null;
        $this->searched = false;
        unset($this->vehicle, $this->history, $this->ownHistory);

        $input = trim($this->q);

        if ($input === '') {
            return;
        }

        $key = 'workshop-find:'.$user->getKey();

        if (RateLimiter::tooManyAttempts($key, self::SEARCHES_PER_MINUTE)) {
            Notification::make()->danger()->title(__("Qidiruv juda ko'p"))->body(__("Bir daqiqadan keyin qayta urinib ko'ring."))->send();

            return;
        }

        RateLimiter::hit($key, 60);

        $vehicle = null;

        if (preg_match(self::QR_PATTERN, $input, $m) === 1) {
            $vehicle = Vehicle::query()->where('public_id', strtoupper($m[1]))->first();
        } else {
            $vehicle = app(FindVehicleAction::class)->handle($input);
        }

        if ($vehicle !== null && Gate::denies('viewBasic', $vehicle)) {
            $vehicle = null;
        }

        $this->vehiclePublicId = $vehicle?->public_id;
        $this->searched = true;

        if ($vehicle !== null && preg_match(self::QR_PATTERN, $input) === 1) {
            $this->q = $vehicle->vin;
        }
    }

    /**
     * QR skanerdan kelgan matn.
     */
    public function scanned(string $text): void
    {
        $this->q = mb_substr(trim($text), 0, 255);
        $this->search();
    }

    public function clear(): void
    {
        $this->q = '';
        $this->vehiclePublicId = null;
        $this->searched = false;
        unset($this->vehicle, $this->history, $this->ownHistory);
    }

    #[Computed]
    public function vehicle(): ?Vehicle
    {
        if ($this->vehiclePublicId === null) {
            return null;
        }

        $vehicle = Vehicle::query()
            ->where('public_id', $this->vehiclePublicId)
            ->with(['plates' => static fn ($q) => $q->whereNull('valid_to'), 'createdByWorkshop'])
            ->first();

        return $vehicle !== null && Gate::allows('viewBasic', $vehicle) ? $vehicle : null;
    }

    #[Computed]
    public function canViewHistory(): bool
    {
        $vehicle = $this->vehicle;

        return $vehicle !== null && VehicleHistory::allowed($vehicle, $this->workshop());
    }

    /**
     * @return Collection<int, ServiceVisit>
     */
    #[Computed]
    public function history(): Collection
    {
        $vehicle = $this->vehicle;

        if ($vehicle === null || ! $this->canViewHistory) {
            return new Collection;
        }

        return VehicleHistory::visits($vehicle, $this->workshop(), 50);
    }

    /**
     * FR-6.3: tarix yopiq bo'lsa ham o'z ustaxonasining yozuvlari ("Bizning yozuvlar").
     *
     * @return Collection<int, ServiceVisit>
     */
    #[Computed]
    public function ownHistory(): Collection
    {
        $vehicle = $this->vehicle;
        $workshop = $this->workshop();

        if ($vehicle === null || $workshop === null || $this->canViewHistory) {
            return new Collection;
        }

        return VehicleHistory::ownVisits($vehicle, $workshop, 50);
    }

    public function plate(): ?string
    {
        return $this->vehicle?->plates->first()?->plate;
    }

    public function lastKm(): ?int
    {
        $vehicle = $this->vehicle;
        $workshop = $this->workshop();

        if ($vehicle === null || $workshop === null) {
            return null;
        }

        // Tarix yopiq bo'lsa — faqat shu ustaxonadagi yozuvlar bo'yicha (boshqa ustaxonalar ma'lumoti sizmasin).
        return $this->canViewHistory
            ? VehicleHistory::lastConfirmedKm($vehicle)
            : VehicleHistory::lastConfirmedKm($vehicle, $workshop);
    }

    public function canOpenVisit(): bool
    {
        return $this->vehicle !== null && ServiceVisitResource::canCreate();
    }

    public function openVisitUrl(): ?string
    {
        $vehicle = $this->vehicle;

        return $vehicle !== null ? ServiceVisitResource::getUrl('create', ['vehicle' => $vehicle->public_id]) : null;
    }

    public function visitUrl(ServiceVisit $visit): ?string
    {
        return Gate::allows('view', $visit) && (int) $visit->workshop_id === (int) $this->workshop()?->getKey()
            ? ServiceVisitResource::getUrl('view', ['record' => $visit])
            : null;
    }

    public function redeemUrl(): string
    {
        return RedeemGrant::getUrl(['vin' => $this->vehicle?->vin]);
    }

    public function createVehicleAction(): Action
    {
        return Action::make('createVehicle')
            ->label(__('Yangi pasport yaratish'))
            ->icon('heroicon-o-document-plus')
            ->size('lg')
            ->visible(fn (): bool => $this->searched
                && $this->vehicle === null
                && ($this->workshop()?->isOperational() ?? false))
            ->modalHeading(__('Yangi avtomobil pasporti'))
            ->modalDescription(__("Pasport egasiz (unclaimed) holatda yaratiladi. Egasi keyinchalik o'ziga biriktiradi."))
            ->modalSubmitActionLabel(__('Yaratish'))
            ->fillForm(fn (): array => $this->prefill())
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('vin')
                        ->label(__('VIN'))
                        ->required()
                        // I/O/Q → 1/0, bo'shliq va tire olib tashlanadi (garaj formasi bilan bir xil qoida).
                        // Maydondan chiqqanda BRAUZERDA (serverga so'rovsiz): live(onBlur) so'rovi qaytganda keyingi
                        // maydonga (Marka) yozilgan matnni o'chirib yuborardi. Saqlashda server baribir normallashtiradi.
                        ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (! VinValidator::isValid((string) $value)) {
                                $fail(__('VIN 17 ta belgidan iborat: faqat lotin harflari va raqamlar.'));
                            }
                        })
                        // Band VIN — umumiy "Amal bajarilmadi" emas, maydon ostida aniq xabar (FR-2.2, ARCHITECTURE §14.4).
                        ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            $vin = VinValidator::normalize((string) $value);

                            if (VinValidator::isValid($vin) && Vehicle::query()->where('vin', $vin)->exists()) {
                                $fail(__('Bu VIN band — bu mashinaning pasporti platformada allaqachon mavjud. Uni yuqoridagi qidiruv orqali toping.'));
                            }
                        })
                        ->extraInputAttributes([
                            'style' => 'text-transform: uppercase; font-family: ui-monospace, monospace; letter-spacing: .08em;',
                            'x-on:blur' => "(() => { const v = \$el.value.trim().toUpperCase().replace(/[\\s-]+/g, '').replace(/I/g, '1').replace(/[OQ]/g, '0'); if (v !== \$el.value) { \$el.value = v; \$el.dispatchEvent(new Event('input', { bubbles: true })); } })()",
                        ])
                        ->dehydrateStateUsing(static fn (?string $state): string => VinValidator::normalize((string) $state))
                        ->columnSpanFull(),
                    TextInput::make('plate')
                        ->label(__('Davlat raqami (ixtiyoriy)'))
                        ->maxLength(32)
                        ->placeholder('01 A 123 BC')
                        // Inertia formalari bilan bir xil qoida (kirill harf jim tashlanmaydi — xato beriladi).
                        ->rule(new LicensePlate)
                        ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                            if (filled($value) && PlateNormalizer::isTakenByAnother(PlateNormalizer::normalize((string) $value))) {
                                $fail(PlateNormalizer::takenMessage());
                            }
                        })
                        ->dehydrateStateUsing(static fn (?string $state): ?string => filled($state) ? PlateNormalizer::normalize((string) $state) : null)
                        ->extraInputAttributes(['style' => 'text-transform: uppercase; font-family: ui-monospace, monospace;']),
                    TextInput::make('brand')
                        ->label(__('Marka'))
                        ->required()
                        ->maxLength(60)
                        ->datalist(['Chevrolet', 'Ravon', 'Daewoo', 'Kia', 'Hyundai', 'BYD', 'Toyota', 'Lada', 'Chery', 'Haval']),
                    TextInput::make('model')
                        ->label(__('Model'))
                        ->required()
                        ->maxLength(60),
                    TextInput::make('year')
                        ->label(__('Yil'))
                        ->numeric()
                        ->integer()
                        ->minValue(1980)
                        ->maxValue((int) now()->year + 1)
                        ->required(),
                    TextInput::make('color')
                        ->label(__('Rang'))
                        ->required()
                        ->maxLength(40),
                    TextInput::make('engine')
                        ->label(__('Dvigatel (ixtiyoriy)'))
                        ->maxLength(60),
                ]),
            ])
            ->action(function (array $data): void {
                /** @var User $user */
                $user = Auth::user();
                $workshop = $this->workshop();

                abort_unless($workshop !== null && $user->roleIn($workshop) !== null, 403);
                Gate::authorize('create', Vehicle::class);

                $vehicle = DomainGuard::run(static fn (): Vehicle => app(RegisterVehicle::class)->handle($user, [
                    'vin' => (string) $data['vin'],
                    'brand' => (string) $data['brand'],
                    'model' => (string) $data['model'],
                    'year' => (int) $data['year'],
                    'color' => (string) $data['color'],
                    'engine' => $data['engine'] ?? null,
                    'plate' => $data['plate'] ?? null,
                ], $workshop));

                // FR-2.1: nazorat belgisi mos kelmasa — faqat ogohlantirish (Shimoliy Amerika VIN'lari, WMI 1–5).
                if (VinValidator::checkDigitWarning($vehicle->vin)) {
                    Notification::make()
                        ->warning()
                        ->title(__('Pasport yaratildi — VIN ni tekshiring'))
                        ->body(__("Diqqat: VIN nazorat belgisi (9-belgi) mos kelmadi. Texpasportdagi VIN bilan solishtirib chiqing; xato bo'lsa moderatorga murojaat qiling."))
                        ->persistent()
                        ->send();
                } else {
                    Notification::make()->success()->title(__('Pasport yaratildi'))->body(__('Endi tashrif ochishingiz mumkin.'))->send();
                }

                $this->q = $vehicle->vin;
                $this->search();
            });
    }

    /**
     * Qidiruv matnidan forma uchun boshlang'ich qiymatlar.
     *
     * @return array<string, string|null>
     */
    private function prefill(): array
    {
        $vin = VinValidator::normalize($this->q);

        if (VinValidator::isValid($vin)) {
            return ['vin' => $vin, 'plate' => null];
        }

        return ['vin' => null, 'plate' => mb_strtoupper(trim($this->q))];
    }

    private function workshop(): ?Workshop
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Workshop ? $tenant : null;
    }
}
