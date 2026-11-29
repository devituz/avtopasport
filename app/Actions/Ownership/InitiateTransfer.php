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
            throw new DomainException(__("Egalikni o'zingizga topshirib bo'lmaydi."));
        }

        return DB::transaction(static function () use ($owner, $v, $toPhone): OwnershipTransfer {
            Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            /** @var Ownership|null $current */
            $current = $v->currentOwnership()->first();

            if ($current === null || (int) $current->user_id !== (int) $owner->getKey()) {
                throw new DomainException(__('Faqat mashinaning joriy egasi egalikni topshira oladi.'));
            }

            /** @var OwnershipTransfer|null $pending */
            $pending = OwnershipTransfer::query()
                ->where('vehicle_id', $v->getKey())
                ->where('status', TransferStatus::Initiated->value)
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->latest('id')
                ->first();

            /** @var User|null $recipient */
            $recipient = User::query()->where('phone', $toPhone)->first();

            if ($pending !== null) {
                if ($pending->to_phone !== $toPhone) {
                    throw new DomainException(__(
                        'Bu mashina uchun :phone raqamiga yuborilgan faol taklif bor. Boshqa raqamga yuborish uchun avval uni bekor qiling.',
                        ['phone' => PhoneNormalizer::display($pending->to_phone)],
                    ));
                }

                return self::renew($owner, $pending, $recipient);
            }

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

    /**
     * Shu raqamga qayta yuborish = "Taklifni yangilash": muddat qaytadan 72 soat, va qabul qiluvchi
     * taklifdan KEYIN ro'yxatdan o'tgan bo'lsa — taklif uning akkauntiga bog'lanadi (to_user_id).
     * OTP (P2) yo'qligi sababli bog'lashni egasining o'zi shu qadam bilan tasdiqlaydi.
     */
    private static function renew(User $owner, OwnershipTransfer $transfer, ?User $recipient): OwnershipTransfer
    {
        $oldUserId = $transfer->getAttribute('to_user_id');
        $oldExpiresAt = $transfer->expires_at;
        $linkedNow = $oldUserId === null && $recipient !== null;

        $transfer->update([
            'to_user_id' => $recipient?->getKey() ?? $oldUserId,
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        AuditLogger::log('transfer.renewed', $transfer, [
            'to_user_id' => $oldUserId,
            'expires_at' => $oldExpiresAt,
        ], [
            'to_user_id' => $transfer->getAttribute('to_user_id'),
            'expires_at' => $transfer->expires_at,
            'recipient_linked' => $linkedNow,
        ], $owner);

        if ($linkedNow) {
            $recipient->notify(new TransferInitiated($transfer));
        }

        return $transfer;
    }
}
