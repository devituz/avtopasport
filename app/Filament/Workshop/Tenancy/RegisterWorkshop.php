<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Tenancy;

use App\Actions\Workshops\CreateWorkshop;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Tenancy\RegisterTenant;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Yangi ustaxona ro'yxatdan o'tkazish (FR-4.1) — CreateWorkshop action orqali.
 */
final class RegisterWorkshop extends RegisterTenant
{
    public static function getLabel(): string
    {
        return __("Ustaxonani ro'yxatdan o'tkazish");
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(WorkshopForm::components());
    }

    /**
     * Ro'yxatdan o'tish sahifasidan chiqish yo'li ham bo'lsin (telefonda brauzer "orqaga"si har doim ko'rinmaydi).
     *
     * @return array<Action>
     */
    protected function getFormActions(): array
    {
        return [
            $this->getRegisterFormAction(),
            Action::make('back')
                ->label(__('Garajga qaytish'))
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(route('garage')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRegistration(array $data): Model
    {
        /** @var User $user */
        $user = Auth::user();

        $workshop = DomainGuard::run(static fn () => app(CreateWorkshop::class)->handle($user, [
            'name' => (string) $data['name'],
            'stir' => (string) $data['stir'],
            'address' => (string) $data['address'],
            'city' => (string) $data['city'],
            'phone' => (string) $data['phone'],
            'lat' => $data['lat'] ?? null,
            'lng' => $data['lng'] ?? null,
        ]));

        Notification::make()
            ->success()
            ->title(__("Ustaxona ro'yxatdan o'tdi"))
            ->body(__('Holati: kutilmoqda. Moderator tasdiqlaguncha yozuvlaringiz "tasdiqlanmagan ustaxona" belgisi bilan ko\'rinadi.'))
            ->send();

        return $workshop;
    }
}
