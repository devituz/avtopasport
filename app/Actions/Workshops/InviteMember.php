<?php

declare(strict_types=1);

namespace App\Actions\Workshops;

use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Workshop;
use App\Models\WorkshopMember;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Xodimni telefon bo'yicha qo'shish (FR-4.4). Foydalanuvchi yo'q bo'lsa — taklif (user_id null).
 * Faolsizlantirilgan a'zo qayta qo'shilsa — qayta faollashtiriladi.
 */
final class InviteMember
{
    public function handle(User $admin, Workshop $w, string $phone, WorkshopRole $role): WorkshopMember
    {
        try {
            $phone = PhoneNormalizer::normalize($phone);
        } catch (InvalidArgumentException $e) {
            throw new DomainException($e->getMessage());
        }

        return DB::transaction(static function () use ($admin, $w, $phone, $role): WorkshopMember {
            Workshop::query()->whereKey($w->getKey())->lockForUpdate()->firstOrFail();

            /** @var User|null $user */
            $user = User::query()->where('phone', $phone)->first();

            /** @var WorkshopMember|null $existing */
            $existing = WorkshopMember::query()
                ->where('workshop_id', $w->getKey())
                ->where(static function ($q) use ($user, $phone): void {
                    $q->where('invited_phone', $phone);

                    if ($user !== null) {
                        $q->orWhere('user_id', $user->getKey());
                    }
                })
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->active) {
                throw new DomainException($existing->isPendingInvite()
                    ? __('Bu raqamga taklif allaqachon yuborilgan.')
                    : __("Bu foydalanuvchi allaqachon ustaxona a'zosi."));
            }

            if ($existing !== null) {
                $old = ['active' => false, 'role' => $existing->role];

                $existing->update([
                    'active' => true,
                    'role' => $role,
                    'user_id' => $existing->user_id ?? $user?->getKey(),
                    'invited_by' => $admin->getKey(),
                    'joined_at' => $existing->getAttribute('joined_at') ?? ($user !== null ? now() : null),
                ]);

                AuditLogger::log('workshop.member_reactivated', $existing, $old, ['active' => true, 'role' => $role], $admin);

                return $existing;
            }

            $member = WorkshopMember::query()->create([
                'workshop_id' => $w->getKey(),
                'user_id' => $user?->getKey(),
                'invited_phone' => $phone,
                'role' => $role,
                'active' => true,
                'invited_by' => $admin->getKey(),
                'joined_at' => $user !== null ? now() : null,
            ]);

            AuditLogger::log($user !== null ? 'workshop.member_added' : 'workshop.member_invited', $member, null, [
                'workshop_id' => $w->getKey(),
                'user_id' => $user?->getKey(),
                'invited_phone' => $phone,
                'role' => $role,
            ], $admin);

            return $member;
        });
    }
}
