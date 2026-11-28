<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Support\AuditLogger;
use Illuminate\Console\Command;

/**
 * Audit jurnalining hash zanjirini tekshiradi (FR-10.3).
 */
final class AuditVerify extends Command
{
    protected $signature = 'audit:verify';

    protected $description = 'Audit jurnalining hash zanjirini tekshiradi';

    public function handle(): int
    {
        $count = 0;

        $broken = AuditLogger::verify(static function () use (&$count): void {
            $count++;
        });

        if ($broken !== null) {
            $this->error(sprintf('Zanjir buzilgan: #%d yozuv — %s. Undan oldin %d ta yozuv to\'g\'ri.', $broken['id'], $broken['reason'], $count));

            return self::FAILURE;
        }

        $total = AuditLog::query()->count();
        $this->info(sprintf('OK: %d ta yozuv, zanjir butun.', $total));

        return self::SUCCESS;
    }
}
