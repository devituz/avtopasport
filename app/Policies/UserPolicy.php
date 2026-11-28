<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Admin paneldagi Users resursi. Moderatorlarni faqat super admin tayinlaydi.
 */
final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isModerator();
    }

    public function view(User $user, User $model): bool
    {
        return $user->isModerator() || $user->is($model);
    }

    /**
     * Foydalanuvchilar faqat ro'yxatdan o'tish orqali yaratiladi.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Platforma rolini o'zgartirish — super admin, o'zini emas.
     */
    public function update(User $user, User $model): bool
    {
        return $user->isSuperAdmin() && ! $user->is($model);
    }

    public function changeRole(User $user, User $model): bool
    {
        return $this->update($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }
}
