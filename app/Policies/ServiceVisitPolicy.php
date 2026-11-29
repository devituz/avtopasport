<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Models\Ownership;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Policies\Concerns\ResolvesAccess;

final class ServiceVisitPolicy
{
    use ResolvesAccess;

    public const DISPUTE_WINDOW_DAYS = 30;

    public function __construct(private readonly VehiclePolicy $vehicles) {}

    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $this->hasAnyActiveMembership($user);
    }

    /**
     * O'z ustaxonasining tashrifi yoki mashina tarixini ko'rish huquqi.
     * Draft faqat ustaxona ichida (va moderator — read-only admin panel) ko'rinadi.
     */
    public function view(User $user, ServiceVisit $visit): bool
    {
        if ($user->isModerator()) {
            return true;
        }

        if ($this->isActiveMemberOf($user, (int) $visit->workshop_id)) {
            return true;
        }

        if ($visit->status === VisitStatus::Draft) {
            return false;
        }

        $vehicle = $this->vehicleOf($visit);

        return $vehicle !== null && $this->vehicles->viewHistory($user, $vehicle);
    }

    /**
     * Yangi tashrif: ishlayotgan ustaxonaning aktiv a'zosi.
     * Ustaxona berilmasa (Filament create tugmasi) — kamida bittasida.
     */
    public function create(User $user, ?Workshop $workshop = null): bool
    {
        if ($workshop !== null) {
            return $workshop->isOperational() && $this->isActiveMemberOf($user, (int) $workshop->getKey());
        }

        return $this->hasAnyActiveMembership($user);
    }

    /**
     * Faqat draft va (yaratuvchi yoki ustaxona admini). Ikkalasi ham ustaxonaning aktiv a'zosi bo'lishi shart.
     */
    public function update(User $user, ServiceVisit $visit): bool
    {
        if ($visit->status !== VisitStatus::Draft) {
            return false;
        }

        $role = $this->activeRoleIn($user, (int) $visit->workshop_id);

        if ($role === null) {
            return false;
        }

        return (int) $visit->created_by_user_id === (int) $user->getKey()
            || $role === WorkshopRole::Admin;
    }

    public function submit(User $user, ServiceVisit $visit): bool
    {
        return $visit->status === VisitStatus::Draft
            && $this->isActiveMemberOf($user, (int) $visit->workshop_id)
            && $this->isWorkshopOperational((int) $visit->workshop_id);
    }

    public function confirm(User $user, ServiceVisit $visit): bool
    {
        return $visit->status === VisitStatus::Submitted
            && $this->isWorkshopAdminOf($user, (int) $visit->workshop_id);
    }

    public function reject(User $user, ServiceVisit $visit): bool
    {
        return $this->confirm($user, $visit);
    }

    public function acknowledge(User $user, ServiceVisit $visit): bool
    {
        return $visit->status === VisitStatus::Confirmed
            && $visit->owner_ack_at === null
            && $this->isCurrentOwner($user, (int) $visit->vehicle_id)
            && ! $this->isFromPreviousOwnersPeriod($user, $visit);
    }

    /**
     * Yangi ega oldingi egasi davridagi ishni "to'g'ri" deb tasdiqlay olmaydi: u buni ko'rmagan, tasdiq esa
     * ishonch baliga +20 qo'shadi. E'tiroz bildirish esa mumkin (dispute qoidasi o'zgarmaydi).
     * Egasiz (unclaimed) pasportni o'ziga biriktirgan birinchi ega bundan mustasno — oldingi yozuvlar odatda uniki.
     */
    private function isFromPreviousOwnersPeriod(User $user, ServiceVisit $visit): bool
    {
        $current = Ownership::query()
            ->where('vehicle_id', $visit->vehicle_id)
            ->where('user_id', $user->getKey())
            ->whereNull('ended_at')
            ->first();

        if ($current === null || $visit->visit_date === null || $current->started_at === null) {
            return false;
        }

        if ($visit->visit_date->toDateString() >= $current->started_at->toDateString()) {
            return false;
        }

        return Ownership::query()
            ->where('vehicle_id', $visit->vehicle_id)
            ->where('user_id', '!=', $user->getKey())
            ->whereNotNull('ended_at')
            ->exists();
    }

    /**
     * E'tiroz: joriy egasi, status confirmed, confirmed_at dan 30 kun ichida.
     */
    public function dispute(User $user, ServiceVisit $visit): bool
    {
        if ($visit->status !== VisitStatus::Confirmed || $visit->confirmed_at === null) {
            return false;
        }

        if ($visit->confirmed_at->copy()->addDays(self::DISPUTE_WINDOW_DAYS)->isPast()) {
            return false;
        }

        return $this->isCurrentOwner($user, (int) $visit->vehicle_id);
    }

    /**
     * Tuzatish yozuvi (amends_visit_id): ustaxona admini, asl yozuv confirmed yoki disputed.
     */
    public function createCorrection(User $user, ServiceVisit $visit): bool
    {
        return in_array($visit->status, [VisitStatus::Confirmed, VisitStatus::Disputed], true)
            && $this->isWorkshopAdminOf($user, (int) $visit->workshop_id)
            && $this->isWorkshopOperational((int) $visit->workshop_id);
    }

    /**
     * Dalil yuklash: ustaxona a'zosi, tashrif draft yoki submitted.
     */
    public function uploadEvidence(User $user, ServiceVisit $visit): bool
    {
        return in_array($visit->status, [VisitStatus::Draft, VisitStatus::Submitted], true)
            && $this->isActiveMemberOf($user, (int) $visit->workshop_id);
    }

    /**
     * Xizmat yozuvlari hech qachon o'chirilmaydi (draft ham, super admin ham).
     */
    public function delete(User $user, ServiceVisit $visit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, ServiceVisit $visit): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, ServiceVisit $visit): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, ServiceVisit $visit): bool
    {
        return false;
    }

    private function vehicleOf(ServiceVisit $visit): ?Vehicle
    {
        if ($visit->relationLoaded('vehicle')) {
            return $visit->getRelation('vehicle');
        }

        return Vehicle::query()->find((int) $visit->vehicle_id);
    }
}
