<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Ownership\ExpireTransfers as ExpireTransfersAction;
use Illuminate\Console\Command;

/**
 * Muddati o'tgan egalik topshirish takliflarini `expired` qiladi.
 */
final class ExpireTransfers extends Command
{
    protected $signature = 'transfers:expire';

    protected $description = "Muddati o'tgan egalik topshirish takliflarini yopadi";

    public function handle(ExpireTransfersAction $action): int
    {
        $count = $action->handle();

        $this->info(sprintf('%d ta taklif muddati o\'tgan deb belgilandi.', $count));

        return self::SUCCESS;
    }
}
