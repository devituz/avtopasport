<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Xodimni faolsizlantirish / qayta faollashtirish (FR-4.5: xodim o'chirilmaydi).
 * Ruxsat: WorkshopMemberPolicy::update (chaqiruvchi tekshiradi).
 */
final class SetMemberActive
{
    public function handle(User $admin, WorkshopMember $member, bool $active): WorkshopMember
    {
        return DB::transaction(static function () use ($admin, $member, $active): WorkshopMember {
            /** @var WorkshopMember $locked */
            $locked = WorkshopMember::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();

            if ((bool) $locked->active === $active) {
                return $locked;
            }

            if (! $active) {
                if ($locked->user_id !== null && (int) $locked->user_id === (int) $admin->getKey()) {
                    throw new DomainException(__("O'zingizni faolsizlantira olmaysiz."));
                }

                $isLastAdmin = $locked->role === WorkshopRole::Admin
                    && ! WorkshopMember::query()
                        ->where('workshop_id', $locked->workshop_id)
                        ->where('role', WorkshopRole::Admin->value)
                        ->where('active', true)
                        ->whereNotNull('user_id')
                        ->whereKeyNot($locked->getKey())
                        ->exists();

                if ($isLastAdmin) {
                    throw new DomainException(__("Ustaxonaning oxirgi adminini faolsizlantirib bo'lmaydi."));
                }
            }

            $locked->update(['active' => $active]);

            AuditLogger::log(
                $active ? 'workshop.member_reactivated' : 'workshop.member_deactivated',
                $locked,
                ['active' => ! $active],
                ['active' => $active],
                $admin,
            );

            $member->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
