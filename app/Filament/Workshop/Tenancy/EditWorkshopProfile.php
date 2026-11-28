<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Tenancy;

use App\Exceptions\DomainException;
use App\Filament\Workshop\Support\DomainGuard;
use App\Models\User;
use App\Models\Workshop;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use Filament\Pages\Tenancy\EditTenantProfile;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Ustaxona profili (faqat ustaxona admini — WorkshopPolicy::update). STIR va holat o'zgarmaydi.
 */
final class EditWorkshopProfile extends EditTenantProfile
{
    private const EDITABLE = ['name', 'address', 'city', 'phone', 'lat', 'lng'];

    public static function getLabel(): string
    {
        return 'Ustaxona profili';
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

        return DomainGuard::run(static function () use ($record, $data, $user): Workshop {
            $changes = array_intersect_key($data, array_flip(self::EDITABLE));

            foreach (['name' => 'Nomi', 'address' => 'Manzil', 'city' => 'Shahar'] as $field => $label) {
                if (trim((string) ($changes[$field] ?? '')) === '') {
                    throw new DomainException("{$label} kiritilishi shart.");
                }
                $changes[$field] = trim((string) $changes[$field]);
            }

            try {
                $changes['phone'] = PhoneNormalizer::normalize((string) ($changes['phone'] ?? ''));
            } catch (InvalidArgumentException $e) {
                throw new DomainException($e->getMessage());
            }

            $changes['lat'] = filled($changes['lat'] ?? null) ? $changes['lat'] : null;
            $changes['lng'] = filled($changes['lng'] ?? null) ? $changes['lng'] : null;

            return DB::transaction(static function () use ($record, $changes, $user): Workshop {
                $old = $record->only(array_keys($changes));
                $record->update($changes);

                AuditLogger::log('workshop.profile_updated', $record, $old, $record->only(array_keys($changes)), $user);

                return $record;
            });
        });
    }

    protected function getSavedNotificationTitle(): string
    {
        return 'Profil saqlandi';
    }
}
