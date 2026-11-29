<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Policies\Concerns\ResolvesAccess;

final class DisputePolicy
{
    use ResolvesAccess;

    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $this->hasAnyActiveMembership($user);
    }

    public function view(User $user, Dispute $dispute): bool
    {
        if ($user->isModerator() || (int) $dispute->opened_by_user_id === (int) $user->getKey()) {
            return true;
        }

        $workshopId = $this->workshopIdOf($dispute);

        return $workshopId !== null && $this->isActiveMemberOf($user, $workshopId);
    }

    /**
     * Nizo ServiceVisitPolicy::dispute orqali ochiladi (OpenDispute), resurs orqali emas.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Ustaxona javobi — tashrif ustaxonasining admini, nizo `open` (javob bir marta yoziladi: `workshop_responded`
     * holatida ham nizo ochiq hisoblanadi, lekin qayta javob RespondDispute'da rad etiladi — tugma ham ko'rinmasin).
     */
    public function respond(User $user, Dispute $dispute): bool
    {
        if ($dispute->status !== DisputeStatus::Open) {
            return false;
        }

        $workshopId = $this->workshopIdOf($dispute);

        return $workshopId !== null && $this->isWorkshopAdminOf($user, $workshopId);
    }

    public function resolve(User $user, Dispute $dispute): bool
    {
        return $user->isModerator();
    }

    public function update(User $user, Dispute $dispute): bool
    {
        return false;
    }

    public function delete(User $user, Dispute $dispute): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Dispute $dispute): bool
    {
        return false;
    }

    public function forceDelete(User $user, Dispute $dispute): bool
    {
        return false;
    }

    private function workshopIdOf(Dispute $dispute): ?int
    {
        if ($dispute->relationLoaded('visit')) {
            /** @var ServiceVisit|null $visit */
            $visit = $dispute->getRelation('visit');

            return $visit === null ? null : (int) $visit->workshop_id;
        }

        $workshopId = ServiceVisit::query()->whereKey($dispute->service_visit_id)->value('workshop_id');

        return $workshopId === null ? null : (int) $workshopId;
    }
}
