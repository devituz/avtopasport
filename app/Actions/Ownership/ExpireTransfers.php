<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\TransferStatus;
use App\Models\OwnershipTransfer;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Muddati o'tgan `initiated` takliflarni `expired` qiladi (scheduler: `transfers:expire`).
 * Hujjatda alohida Action sifatida yo'q — Console buyrug'i biznes mantiqni o'zi bajarmasligi uchun qo'shilgan.
 */
final class ExpireTransfers
{
    /**
     * @return int Muddati o'tgan deb belgilangan takliflar soni
     */
    public function handle(): int
    {
        $count = 0;

        OwnershipTransfer::query()
            ->where('status', TransferStatus::Initiated->value)
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(200, static function ($transfers) use (&$count): void {
                foreach ($transfers as $candidate) {
                    $count += DB::transaction(static function () use ($candidate): int {
                        /** @var OwnershipTransfer|null $transfer */
                        $transfer = OwnershipTransfer::query()->whereKey($candidate->getKey())->lockForUpdate()->first();

                        if ($transfer === null || $transfer->status !== TransferStatus::Initiated || ! $transfer->isExpired()) {
                            return 0;
                        }

                        $transfer->update(['status' => TransferStatus::Expired, 'decided_at' => now()]);

                        AuditLogger::log('transfer.expired', $transfer, ['status' => TransferStatus::Initiated], ['status' => TransferStatus::Expired]);

                        return 1;
                    });
                }
            });

        return $count;
    }
}
