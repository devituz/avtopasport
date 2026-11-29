<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Tenancy;

use App\Actions\Workshops\UpdateWorkshopProfile;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use App\Models\Workshop;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Ustaxona profili (faqat ustaxona admini — WorkshopPolicy::update). STIR va holat o'zgarmaydi.
 */
final class EditWorkshopProfile extends EditTenantProfile
{
    public static function getLabel(): string
    {
        return __('Ustaxona profili');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(WorkshopForm::components(stirEditable: false));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Workshop $record */
        Gate::authorize('update', $record);

        /** @var User $user */
        $user = Auth::user();

        return DomainGuard::run(static fn (): Workshop => app(UpdateWorkshopProfile::class)->handle($user, $record, $data));
    }

    protected function getSavedNotificationTitle(): string
    {
        return __('Profil saqlandi');
    }
}
