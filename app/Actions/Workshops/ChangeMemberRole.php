<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Xodim rolini o'zgartirish (TZ 2.3, FR-10.1 — audit). Ruxsat: WorkshopMemberPolicy::update (chaqiruvchi tekshiradi).
 *
 * - admin o'z rolini o'zgartira olmaydi;
 * - ustaxonaning oxirgi faol adminini usta qilib bo'lmaydi (ustaxona adminsiz qolmasin);
 * - kutilayotgan taklifda (user_id null) — taklif qilingan rol o'zgaradi.
 */
final class ChangeMemberRole
{
    public function handle(User $admin, WorkshopMember $member, WorkshopRole $role): WorkshopMember
    {
        return DB::transaction(static function () use ($admin, $member, $role): WorkshopMember {
            // Ustaxona qatori bloklanadi: ikki admin bir vaqtda bir-birini usta qilib, ustaxona adminsiz qolmasligi uchun.
            Workshop::query()->whereKey($member->workshop_id)->lockForUpdate()->firstOrFail();

            /** @var WorkshopMember $locked */
            $locked = WorkshopMember::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();

            /** @var Workshop $workshop */
            $workshop = Workshop::query()->findOrFail($locked->workshop_id);

            if ($admin->roleIn($workshop) !== WorkshopRole::Admin) {
                throw new DomainException(__("Rolni faqat ustaxona admini o'zgartira oladi."));
            }

            if ($locked->user_id !== null && (int) $locked->user_id === (int) $admin->getKey()) {
                throw new DomainException(__("O'z rolingizni o'zgartira olmaysiz."));
            }

            $old = $locked->role;

            if ($old === $role) {
                return $locked;
            }

            $isLastAdmin = $old === WorkshopRole::Admin
                && (bool) $locked->active
                && ! WorkshopMember::query()
                    ->where('workshop_id', $locked->workshop_id)
                    ->where('role', WorkshopRole::Admin->value)
                    ->where('active', true)
                    ->whereNotNull('user_id')
                    ->whereKeyNot($locked->getKey())
                    ->exists();

            if ($isLastAdmin) {
                throw new DomainException(__("Ustaxonaning oxirgi adminini usta qilib bo'lmaydi."));
            }

            $locked->update(['role' => $role]);

            AuditLogger::log('workshop.member_role_changed', $locked, ['role' => $old], ['role' => $role], $admin);

            $member->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
