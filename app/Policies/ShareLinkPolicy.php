<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ShareLink;
use App\Models\User;
use App\Policies\Concerns\ResolvesAccess;

/**
 * Yaratish VehiclePolicy::manage orqali tekshiriladi. Bu yerda — mavjud havolani ko'rish/bekor qilish.
 */
final class ShareLinkPolicy
{
    use ResolvesAccess;

    public function view(User $user, ShareLink $link): bool
    {
        return $user->isModerator() || $this->isCurrentOwner($user, (int) $link->vehicle_id);
    }

    /**
     * Bekor qilish — mashinaning joriy egasi.
     */
    public function revoke(User $user, ShareLink $link): bool
    {
        return $this->isCurrentOwner($user, (int) $link->vehicle_id);
    }

    /**
     * DELETE /garage/shares/{share} — aslida revoke (yozuv o'chirilmaydi).
     */
    public function delete(User $user, ShareLink $link): bool
    {
        return $this->revoke($user, $link);
    }

    public function update(User $user, ShareLink $link): bool
    {
        return false;
    }

    public function forceDelete(User $user, ShareLink $link): bool
    {
        return false;
    }
}
