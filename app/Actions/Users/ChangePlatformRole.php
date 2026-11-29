<?php

declare(strict_types=1);

namespace App\Actions\Users;

use App\Enums\PlatformRole;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Super admin foydalanuvchining platforma rolini o'zgartiradi (user/moderator/super_admin).
 * Ruxsat: UserPolicy::changeRole (chaqiruvchi tekshiradi). O'z rolini o'zgartirib bo'lmaydi.
 */
final class ChangePlatformRole
{
    public function handle(User $admin, User $target, PlatformRole $role): User
    {
        if ($admin->is($target)) {
            throw new DomainException(__("O'z rolingizni o'zgartira olmaysiz."));
        }

        return DB::transaction(static function () use ($admin, $target, $role): User {
            /** @var User $user */
            $user = User::query()->whereKey($target->getKey())->lockForUpdate()->firstOrFail();
            $old = $user->platform_role;

            if ($old === $role) {
                return $user;
            }

            // Platforma boshqaruvsiz qolmasin: oxirgi super adminni pasaytirib bo'lmaydi.
            if ($old === PlatformRole::SuperAdmin
                && ! User::query()->where('platform_role', PlatformRole::SuperAdmin->value)->whereKeyNot($user->getKey())->exists()) {
                throw new DomainException(__("Oxirgi super adminning rolini o'zgartirib bo'lmaydi."));
            }

            $user->forceFill(['platform_role' => $role])->save();

            AuditLogger::log('user.role_changed', $user, ['platform_role' => $old], ['platform_role' => $role], $admin);

            $target->setRawAttributes($user->getAttributes(), true);

            return $user;
        });
    }
}
