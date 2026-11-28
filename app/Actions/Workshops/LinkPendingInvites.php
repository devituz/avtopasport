<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Models\User;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Ro'yxatdan o'tgan foydalanuvchini uning telefoniga yuborilgan takliflarga ulaydi (FR-4.4).
 * Hujjatda alohida Action yo'q — AuthController (register) chaqirishi uchun qo'shilgan.
 *
 * Xavfsizlik: telefon OTP bilan tasdiqlanmaguncha (P2) admin rolidagi taklif faol emas holda
 * ulanadi — ustaxona admini paneldagi "Qayta faollashtirish" (InviteMember) bilan tasdiqlaydi.
 * Usta (mechanic) taklifi FR-4.4 bo'yicha darhol faol bo'ladi.
 */
final class LinkPendingInvites
{
    /**
     * @return int Ulangan takliflar soni
     */
    public function handle(User $user): int
    {
        return DB::transaction(static function () use ($user): int {
            $invites = WorkshopMember::query()
                ->whereNull('user_id')
                ->where('invited_phone', $user->phone)
                ->lockForUpdate()
                ->get();

            $linked = 0;

            foreach ($invites as $invite) {
                $alreadyMember = WorkshopMember::query()
                    ->where('workshop_id', $invite->workshop_id)
                    ->where('user_id', $user->getKey())
                    ->exists();

                if ($alreadyMember) {
                    continue;
                }

                $needsApproval = $invite->role === WorkshopRole::Admin && $user->phone_verified_at === null;

                $invite->update([
                    'user_id' => $user->getKey(),
                    'joined_at' => now(),
                    'active' => $needsApproval ? false : $invite->active,
                ]);

                AuditLogger::log(
                    $needsApproval ? 'workshop.invite_pending_approval' : 'workshop.invite_accepted',
                    $invite,
                    ['user_id' => null],
                    ['user_id' => $user->getKey(), 'active' => $invite->active],
                    $user,
                );

                $linked++;
            }

            return $linked;
        });
    }
}
