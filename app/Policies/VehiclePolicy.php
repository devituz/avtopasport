<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\VehicleStatus;
use App\Enums\WorkshopStatus;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Policies\Concerns\ResolvesAccess;

final class VehiclePolicy
{
    use ResolvesAccess;

    /**
     * Ro'yxat: moderator, aktiv ustaxona a'zosi yoki mashina egasi (ro'yxatning o'zi so'rov bilan cheklanadi).
     */
    public function viewAny(User $user): bool
    {
        return $user->isModerator()
            || $this->hasAnyActiveMembership($user)
            || $this->ownsAnyVehicle($user);
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $this->viewBasic($user, $vehicle);
    }

    /**
     * Qisqa ma'lumot (marka, model, yil, rang, holat): istalgan aktiv ustaxona a'zosi yoki egasi.
     * Moderator ham ko'radi (admin panel).
     */
    public function viewBasic(User $user, Vehicle $vehicle): bool
    {
        return $user->isModerator()
            || $this->hasAnyActiveMembership($user)
            || $this->isCurrentOwner($user, $vehicle);
    }

    /**
     * To'liq xizmat tarixi.
     */
    public function viewHistory(User $user, Vehicle $vehicle): bool
    {
        if ($user->isModerator()) {
            return true;
        }

        if ($this->isCurrentOwner($user, $vehicle)) {
            return true;
        }

        if ($this->hasActiveGrant($user, $vehicle)) {
            return true;
        }

        return $vehicle->status === VehicleStatus::Unclaimed
            && $this->isVerifiedWorkshopMember($user);
    }

    /**
     * To'liq tarix — aniq bitta ustaxona nomidan (Filament Workshop paneli, joriy tenant).
     *
     * `viewHistory` foydalanuvchining ISTALGAN ustaxonasiga berilgan grant'ni hisoblaydi; ikki ustaxonada
     * ishlaydigan usta A'ga berilgan grant bilan B panelida tarix ko'rmasligi uchun panel shu metodni ishlatadi:
     * foydalanuvchi aynan shu ustaxonaning aktiv a'zosi, ustaxona ishlayapti (pending|verified) va
     * grant aynan shu ustaxonaga berilgan — yoki mashina egasiz va shu ustaxona verified.
     * Moderator va joriy egasi — `viewHistory` dagi kabi har doim ko'radi.
     *
     * Chaqirish: Gate::allows('viewHistoryIn', [$vehicle, $workshop]).
     */
    public function viewHistoryIn(User $user, Vehicle $vehicle, Workshop $workshop): bool
    {
        if ($user->isModerator() || $this->isCurrentOwner($user, $vehicle)) {
            return true;
        }

        $workshopId = (int) $workshop->getKey();

        if (! $this->isActiveMemberOf($user, $workshopId)) {
            return false;
        }

        $status = $this->workshopStatus($workshopId);

        if (! in_array($status, [WorkshopStatus::Pending, WorkshopStatus::Verified], true)) {
            return false;
        }

        if ($this->hasActiveGrantFor($vehicle, $workshopId)) {
            return true;
        }

        return $vehicle->status === VehicleStatus::Unclaimed && $status === WorkshopStatus::Verified;
    }

    /**
     * Plate, share link, grant, transfer — faqat joriy egasi.
     */
    public function manage(User $user, Vehicle $vehicle): bool
    {
        return $this->isCurrentOwner($user, $vehicle);
    }

    /**
     * Egasiz (unclaimed) pasportni o'ziga biriktirish.
     */
    public function claim(User $user, Vehicle $vehicle): bool
    {
        return $vehicle->status === VehicleStatus::Unclaimed;
    }

    /**
     * Mashina qo'shish: istalgan foydalanuvchi (egasi sifatida) yoki usta (unclaimed).
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Pasport ma'lumotlari to'g'ridan-to'g'ri tahrirlanmaydi (plate — manage orqali).
     */
    public function update(User $user, Vehicle $vehicle): bool
    {
        return false;
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Vehicle $vehicle): bool
    {
        return false;
    }

    public function forceDelete(User $user, Vehicle $vehicle): bool
    {
        return false;
    }
}
