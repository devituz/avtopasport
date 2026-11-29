<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\TransferStatus;
use App\Exceptions\DomainException;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Taklif qilingan yangi ega taklifni rad etadi.
 */
final class DeclineTransfer
{
    public function handle(User $u, OwnershipTransfer $t): OwnershipTransfer
    {
        return DB::transaction(static function () use ($u, $t): OwnershipTransfer {
            /** @var OwnershipTransfer $transfer */
            $transfer = OwnershipTransfer::query()->whereKey($t->getKey())->lockForUpdate()->firstOrFail();

            if ($transfer->status !== TransferStatus::Initiated) {
                throw new DomainException(__('Bu taklif allaqachon yopilgan.'));
            }

            if ($transfer->to_phone !== $u->phone) {
                throw new DomainException(__('Bu taklif sizga yuborilmagan.'));
            }

            $transfer->update([
                'status' => TransferStatus::Declined,
                'to_user_id' => $u->getKey(),
                'decided_at' => now(),
            ]);

            AuditLogger::log('transfer.declined', $transfer, ['status' => TransferStatus::Initiated], ['status' => TransferStatus::Declined], $u);

            $t->setRawAttributes($transfer->getAttributes(), true);

            return $transfer;
        });
    }
}
