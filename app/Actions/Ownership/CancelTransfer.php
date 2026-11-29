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
 * Taklifni yuborgan ega uni bekor qiladi.
 */
final class CancelTransfer
{
    public function handle(User $u, OwnershipTransfer $t): OwnershipTransfer
    {
        return DB::transaction(static function () use ($u, $t): OwnershipTransfer {
            /** @var OwnershipTransfer $transfer */
            $transfer = OwnershipTransfer::query()->whereKey($t->getKey())->lockForUpdate()->firstOrFail();

            if ($transfer->status !== TransferStatus::Initiated) {
                throw new DomainException(__('Bu taklif allaqachon yopilgan.'));
            }

            if ((int) $transfer->getAttribute('from_user_id') !== (int) $u->getKey()) {
                throw new DomainException(__('Faqat taklifni yuborgan ega uni bekor qila oladi.'));
            }

            $transfer->update([
                'status' => TransferStatus::Cancelled,
                'decided_at' => now(),
            ]);

            AuditLogger::log('transfer.cancelled', $transfer, ['status' => TransferStatus::Initiated], ['status' => TransferStatus::Cancelled], $u);

            $t->setRawAttributes($transfer->getAttributes(), true);

            return $transfer;
        });
    }
}
