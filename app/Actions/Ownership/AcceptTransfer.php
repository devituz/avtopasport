<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\OwnershipStatus;
use App\Enums\TransferStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Yangi ega taklifni qabul qiladi: eski egalik tugaydi, yangisi `active`.
 * Eski egasining share link va grant'lari bekor qilinadi (FR-3.5).
 */
final class AcceptTransfer
{
    public function handle(User $newOwner, OwnershipTransfer $t): Ownership
    {
        return DB::transaction(static function () use ($newOwner, $t): Ownership {
            /** @var OwnershipTransfer $transfer */
            $transfer = OwnershipTransfer::query()->whereKey($t->getKey())->lockForUpdate()->firstOrFail();

            if ($transfer->status !== TransferStatus::Initiated) {
                throw new DomainException('Bu taklif allaqachon yopilgan.');
            }

            if ($transfer->isExpired()) {
                throw new DomainException("Taklif muddati o'tgan.");
            }

            if ($transfer->to_phone !== $newOwner->phone) {
                throw new DomainException('Bu taklif sizga yuborilmagan.');
            }

            // Telefon OTP bilan tasdiqlanmaguncha (P2), taklif yuborilganda hali ro'yxatdan
            // o'tmagan raqam egasi uni faqat telefoni tasdiqlangandan keyin qabul qila oladi.
            if (! $transfer->recipientIsTrusted($newOwner)) {
                throw new DomainException("Bu taklifni qabul qilish uchun telefon raqamingiz tasdiqlangan bo'lishi kerak.");
            }

            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->whereKey($transfer->vehicle_id)->lockForUpdate()->firstOrFail();

            /** @var Ownership|null $old */
            $old = $vehicle->currentOwnership()->lockForUpdate()->first();

            if ($old === null || (int) $old->user_id !== (int) $transfer->getAttribute('from_user_id')) {
                throw new DomainException('Taklif yuborgan foydalanuvchi endi bu mashinaning egasi emas.');
            }

            $now = now();
            $oldStatus = $old->status;

            $old->update(['status' => OwnershipStatus::Ended, 'ended_at' => $now]);

            $revokedLinks = ShareLink::query()
                ->where('vehicle_id', $vehicle->getKey())
                ->where('created_by_user_id', $old->user_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $revokedGrants = VehicleAccessGrant::query()
                ->where('vehicle_id', $vehicle->getKey())
                ->where('granted_by_user_id', $old->user_id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $new = Ownership::query()->create([
                'vehicle_id' => $vehicle->getKey(),
                'user_id' => $newOwner->getKey(),
                'status' => OwnershipStatus::Active,
                'started_at' => $now,
            ]);

            $transfer->update([
                'status' => TransferStatus::Accepted,
                'to_user_id' => $newOwner->getKey(),
                'decided_at' => $now,
            ]);

            AuditLogger::log('ownership.ended', $old, ['status' => $oldStatus], [
                'status' => OwnershipStatus::Ended,
                'reason' => 'transfer',
                'revoked_share_links' => $revokedLinks,
                'revoked_grants' => $revokedGrants,
            ], $newOwner);

            AuditLogger::log('ownership.started', $new, null, [
                'vehicle_id' => $vehicle->getKey(),
                'user_id' => $newOwner->getKey(),
                'status' => $new->status,
                'transfer_id' => $transfer->getKey(),
            ], $newOwner);

            AuditLogger::log('transfer.accepted', $transfer, ['status' => TransferStatus::Initiated], ['status' => TransferStatus::Accepted], $newOwner);

            $t->setRawAttributes($transfer->getAttributes(), true);

            return $new;
        });
    }
}
