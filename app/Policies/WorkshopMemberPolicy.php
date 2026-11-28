<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\WorkshopMember;
use App\Policies\Concerns\ResolvesAccess;

/**
 * Workshop paneldagi Members resursi — faqat ustaxona admini. Xodim o'chirilmaydi, faqat faolsizlantiriladi.
 */
final class WorkshopMemberPolicy
{
    use ResolvesAccess;

    public function viewAny(User $user): bool
    {
        return $user->isModerator() || $this->hasAnyActiveMembership($user);
    }

    public function view(User $user, WorkshopMember $member): bool
    {
        return $user->isModerator() || $this->isActiveMemberOf($user, (int) $member->workshop_id);
    }

    public function create(User $user): bool
    {
        return $this->hasAnyActiveMembership($user);
    }

    /**
     * Rol o'zgartirish / faolsizlantirish. Admin o'zini o'zgartira olmaydi (ustaxona adminsiz qolmasligi uchun).
     */
    public function update(User $user, WorkshopMember $member): bool
    {
        return $this->isWorkshopAdminOf($user, (int) $member->workshop_id)
            && (int) $member->user_id !== (int) $user->getKey();
    }

    public function delete(User $user, WorkshopMember $member): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, WorkshopMember $member): bool
    {
        return false;
    }

    public function forceDelete(User $user, WorkshopMember $member): bool
    {
        return false;
    }
}
