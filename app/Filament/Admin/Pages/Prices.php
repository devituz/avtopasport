<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Models\User;
use App\Support\AuditLogger;
use App\Support\Pricing;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Narxlar — faqat super admin. Pilot davrida 0 so'm (bepul); keyin shu yerdan o'zgartiriladi.
 *
 * @property-read Schema $form
 */
final class Prices extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.admin.pages.prices';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('Narxlar');
    }

    public function getTitle(): string
    {
        return __('Narxlar');
    }

    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->form->fill([...Pricing::all(), 'access_hours' => Pricing::accessHours(), ...Pricing::payment()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Narxlar'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('bank_report')
                            ->label(__('Bank / lizing / sug‘urta: 1 VIN hisoboti'))
                            ->helperText(__('0 — bepul (pilot). Ustaxona va mashina egasi uchun xizmat doim bepul.'))
                            ->numeric()->integer()->minValue(0)->maxValue(Pricing::MAX)
                            ->suffix(__("so'm"))
                            ->required(),
                        TextInput::make('premium')
                            ->label(__('Ulashilgan havolada tarixni ochish'))
                            ->helperText(__('Havolani ochgan odam shu summani to‘lab tarixni ko‘radi. 0 — havola bepul ochiladi.'))
                            ->numeric()->integer()->minValue(0)->maxValue(Pricing::MAX)
                            ->suffix(__("so'm"))
                            ->required(),
                        TextInput::make('access_hours')
                            ->label(__('To‘lovdan keyin necha soat ochiq'))
                            ->helperText(__('Masalan: 24 — bir kun, 168 — bir hafta.'))
                            ->numeric()->integer()->minValue(1)->maxValue(24 * 365)
                            ->suffix(__('soat'))
                            ->required(),
                    ]),
                Section::make(__('To‘lov rekvizitlari'))
                    ->description(__('To‘lov sahifasida ko‘rsatiladi: bank o‘tkazmasi (hisob-faktura) uchun. Payme / Click ID kiritilsa, tugmalar haqiqiy to‘lov sahifasini ochadi.'))
                    ->columns(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('recipient')->label(__('Qabul qiluvchi (firma nomi)'))->maxLength(255),
                        TextInput::make('inn')->label(__('STIR (INN)'))->maxLength(20),
                        TextInput::make('bank_name')->label(__('Bank'))->maxLength(255),
                        TextInput::make('mfo')->label(__('MFO'))->maxLength(10),
                        TextInput::make('account')->label(__('Hisob raqami'))->maxLength(32)->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('payme_merchant_id')->label(__('Payme merchant ID (ixtiyoriy)'))->maxLength(64)->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('click_service_id')->label(__('Click service ID (ixtiyoriy)'))->maxLength(32)->extraInputAttributes(['class' => 'font-mono']),
                        TextInput::make('click_merchant_id')->label(__('Click merchant ID (ixtiyoriy)'))->maxLength(32)->extraInputAttributes(['class' => 'font-mono']),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        /** @var array<string, mixed> $data */
        $data = $this->form->getState();
        $old = Pricing::all();

        Pricing::save($data);

        /** @var User $user */
        $user = Auth::user();
        AuditLogger::log('pricing.updated', $user, $old, Pricing::all(), $user);

        Notification::make()->title(__('Narxlar saqlandi'))->success()->send();
    }
}
