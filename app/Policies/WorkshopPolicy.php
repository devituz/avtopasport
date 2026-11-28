<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Workshop;
use App\Policies\Concerns\ResolvesAccess;

final class WorkshopPolicy
{
    use ResolvesAccess;

    public function viewAny(User $user): bool
    {
        return $user->isModerator();
    }

    public function view(User $user, Workshop $workshop): bool
    {
        return $user->isModerator() || $this->isActiveMemberOf($user, (int) $workshop->getKey());
    }

    /**
     * Ustaxona ro'yxatdan o'tkazish (yaratilganda pending).
     */
    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Profilni tahrirlash — ustaxona admini.
     */
    public function update(User $user, Workshop $workshop): bool
    {
        return $this->isWorkshopAdminOf($user, (int) $workshop->getKey());
    }

    public function manageMembers(User $user, Workshop $workshop): bool
    {
        return $this->isWorkshopAdminOf($user, (int) $workshop->getKey());
    }

    /**
     * pending → verified / suspended / blocked — faqat super admin.
     */
    public function setStatus(User $user, Workshop $workshop): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Workshop $workshop): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Workshop $workshop): bool
    {
        return false;
    }

    public function forceDelete(User $user, Workshop $workshop): bool
    {
        return false;
    }
}
