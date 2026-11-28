<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Ownership;
use App\Models\User;

final class OwnershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator();
    }

    public function view(User $user, Ownership $ownership): bool
    {
        return $user->isModerator() || (int) $ownership->user_id === (int) $user->getKey();
    }

    /**
     * Egalik da'vosini tasdiqlash / rad etish — moderator.
     */
    public function verify(User $user, Ownership $ownership): bool
    {
        return $user->isModerator();
    }

    /**
     * Texpasport hujjatini ochish — faqat moderator (shaxsiy ma'lumot).
     */
    public function viewDocument(User $user, Ownership $ownership): bool
    {
        return $user->isModerator();
    }

    /**
     * Egalik faqat Action'lar orqali yaratiladi va o'zgaradi.
     */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Ownership $ownership): bool
    {
        return false;
    }

    public function delete(User $user, Ownership $ownership): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Ownership $ownership): bool
    {
        return false;
    }

    public function forceDelete(User $user, Ownership $ownership): bool
    {
        return false;
    }
}
