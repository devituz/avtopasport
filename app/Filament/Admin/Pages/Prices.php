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
        $this->form->fill(Pricing::all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('bank_report')
                    ->label(__('Bank / lizing / sug‘urta: 1 VIN hisoboti'))
                    ->helperText(__('0 — bepul (pilot). Ustaxona va mashina egasi uchun xizmat doim bepul.'))
                    ->numeric()->integer()->minValue(0)->maxValue(Pricing::MAX)
                    ->suffix(__("so'm"))
                    ->required(),
                TextInput::make('premium')
                    ->label(__('Xaridor uchun Premium hisobot'))
                    ->helperText(__('PDF sertifikat va 30 kunlik havola. 0 — bepul.'))
                    ->numeric()->integer()->minValue(0)->maxValue(Pricing::MAX)
                    ->suffix(__("so'm"))
                    ->required(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);

        /** @var array{bank_report: int|string, premium: int|string} $data */
        $data = $this->form->getState();
        $old = Pricing::all();

        Pricing::set((int) $data['bank_report'], (int) $data['premium']);

        /** @var User $user */
        $user = Auth::user();
        AuditLogger::log('pricing.updated', $user, $old, Pricing::all(), $user);

        Notification::make()->title(__('Narxlar saqlandi'))->success()->send();
    }
}
