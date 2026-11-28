<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\TransferStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\TransferInitiated;
use App\Support\AuditLogger;
use App\Support\PhoneNormalizer;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Egalikni boshqa telefon raqamiga topshirish taklifi (72 soat).
 */
final class InitiateTransfer
{
    public const TTL_HOURS = 72;

    public function handle(User $owner, Vehicle $v, string $toPhone): OwnershipTransfer
    {
        try {
            $toPhone = PhoneNormalizer::normalize($toPhone);
        } catch (InvalidArgumentException $e) {
            throw new DomainException($e->getMessage());
        }

        if ($toPhone === $owner->phone) {
            throw new DomainException("Egalikni o'zingizga topshirib bo'lmaydi.");
        }

        return DB::transaction(static function () use ($owner, $v, $toPhone): OwnershipTransfer {
            Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            /** @var Ownership|null $current */
            $current = $v->currentOwnership()->first();

            if ($current === null || (int) $current->user_id !== (int) $owner->getKey()) {
                throw new DomainException('Faqat mashinaning joriy egasi egalikni topshira oladi.');
            }

            $hasPending = OwnershipTransfer::query()
                ->where('vehicle_id', $v->getKey())
                ->where('status', TransferStatus::Initiated->value)
                ->where('expires_at', '>', now())
                ->exists();

            if ($hasPending) {
                throw new DomainException('Bu mashina uchun faol topshirish taklifi bor. Avval uni bekor qiling.');
            }

            /** @var User|null $recipient */
            $recipient = User::query()->where('phone', $toPhone)->first();

            $transfer = OwnershipTransfer::query()->create([
                'vehicle_id' => $v->getKey(),
                'from_user_id' => $owner->getKey(),
                'to_phone' => $toPhone,
                'to_user_id' => $recipient?->getKey(),
                'status' => TransferStatus::Initiated,
                'expires_at' => now()->addHours(self::TTL_HOURS),
            ]);

            AuditLogger::log('transfer.initiated', $transfer, null, [
                'vehicle_id' => $v->getKey(),
                'from_user_id' => $owner->getKey(),
                'to_phone' => $toPhone,
                'expires_at' => $transfer->expires_at,
            ], $owner);

            $recipient?->notify(new TransferInitiated($transfer));

            return $transfer;
        });
    }
}
