<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Enums\OwnershipStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Models\Ownership;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use Illuminate\Database\Eloquent\Builder;

/**
 * Policy'lar uchun umumiy tekshiruvlar.
 *
 * Munosabatlar lazy-load qilinmaydi (Model::shouldBeStrict bilan Filament jadvallarida
 * LazyLoadingViolation chiqmasligi uchun) — kerakli ma'lumot to'g'ridan-to'g'ri so'rov bilan olinadi.
 */
trait ResolvesAccess
{
    protected function activeRoleIn(User $user, int $workshopId): ?WorkshopRole
    {
        /** @var WorkshopMember|null $membership */
        $membership = WorkshopMember::query()
            ->where('workshop_id', $workshopId)
            ->where('user_id', $user->getKey())
            ->where('active', true)
            ->first(['id', 'role']);

        return $membership?->role;
    }

    protected function isActiveMemberOf(User $user, int $workshopId): bool
    {
        return $this->activeRoleIn($user, $workshopId) !== null;
    }

    protected function isWorkshopAdminOf(User $user, int $workshopId): bool
    {
        return $this->activeRoleIn($user, $workshopId) === WorkshopRole::Admin;
    }

    protected function hasAnyActiveMembership(User $user): bool
    {
        return WorkshopMember::query()
            ->where('user_id', $user->getKey())
            ->where('active', true)
            ->exists();
    }

    protected function workshopStatus(int $workshopId): ?WorkshopStatus
    {
        /** @var Workshop|null $workshop */
        $workshop = Workshop::query()->whereKey($workshopId)->first(['id', 'status']);

        return $workshop?->status;
    }

    protected function isWorkshopOperational(int $workshopId): bool
    {
        return in_array($this->workshopStatus($workshopId), [WorkshopStatus::Pending, WorkshopStatus::Verified], true);
    }

    /**
     * Joriy egasi: ended_at null va holati pending_verification yoki active.
     */
    protected function isCurrentOwner(User $user, Vehicle|int $vehicle): bool
    {
        $vehicleId = $vehicle instanceof Vehicle ? (int) $vehicle->getKey() : $vehicle;

        return Ownership::query()
            ->where('vehicle_id', $vehicleId)
            ->where('user_id', $user->getKey())
            ->whereNull('ended_at')
            ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value])
            ->exists();
    }

    protected function ownsAnyVehicle(User $user): bool
    {
        return Ownership::query()
            ->where('user_id', $user->getKey())
            ->whereNull('ended_at')
            ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value])
            ->exists();
    }

    /**
     * Foydalanuvchi aktiv a'zo bo'lgan va ishlayotgan (pending|verified) ustaxonalardan biriga
     * shu mashina uchun aktiv grant berilganmi.
     */
    protected function hasActiveGrant(User $user, Vehicle $vehicle): bool
    {
        return $this->activeGrantQuery($vehicle)
            ->whereIn('workshop_id', WorkshopMember::query()
                ->select('workshop_members.workshop_id')
                ->join('workshops', 'workshops.id', '=', 'workshop_members.workshop_id')
                ->where('workshop_members.user_id', $user->getKey())
                ->where('workshop_members.active', true)
                ->whereIn('workshops.status', [WorkshopStatus::Pending->value, WorkshopStatus::Verified->value]))
            ->exists();
    }

    /**
     * Aynan shu ustaxonaga berilgan aktiv grant (tenant chegarasi: boshqa ustaxonaga berilgan grant hisoblanmaydi).
     */
    protected function hasActiveGrantFor(Vehicle $vehicle, int $workshopId): bool
    {
        return $this->activeGrantQuery($vehicle)
            ->where('workshop_id', $workshopId)
            ->exists();
    }

    /**
     * Aktiv grant'lar; faqat joriy ega bergan bo'lsa amal qiladi (FR-3.5, ikkinchi himoya qatlami).
     *
     * @return Builder<VehicleAccessGrant>
     */
    private function activeGrantQuery(Vehicle $vehicle): Builder
    {
        return VehicleAccessGrant::query()
            ->active()
            ->where('vehicle_id', $vehicle->getKey())
            ->whereIn('granted_by_user_id', Ownership::query()
                ->select('user_id')
                ->where('vehicle_id', $vehicle->getKey())
                ->whereNull('ended_at')
                ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value]));
    }

    /**
     * Foydalanuvchi verified ustaxonaning aktiv a'zosimi.
     */
    protected function isVerifiedWorkshopMember(User $user): bool
    {
        return WorkshopMember::query()
            ->join('workshops', 'workshops.id', '=', 'workshop_members.workshop_id')
            ->where('workshop_members.user_id', $user->getKey())
            ->where('workshop_members.active', true)
            ->where('workshops.status', WorkshopStatus::Verified->value)
            ->exists();
    }
}
