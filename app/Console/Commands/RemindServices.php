<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Ownership;
use App\Models\ServiceItem;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\ServiceDue;
use App\Support\UpcomingServices;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * «Burilish» 3 (T027): muddati yaqinlashgan / o'tgan xizmatlar uchun joriy egaga bitta eslatma
 * (har ish uchun bir marta — `service_reminders`).
 */
final class RemindServices extends Command
{
    protected $signature = 'services:remind';

    protected $description = 'Keyingi xizmat vaqti yaqinlashgan mashina egalariga eslatma yuboradi';

    public function handle(): int
    {
        $sent = 0;

        $vehicleIds = ServiceItem::query()
            ->join('service_visits', 'service_visits.id', '=', 'service_items.service_visit_id')
            ->where(static fn ($q) => $q->whereNotNull('next_service_km')->orWhereNotNull('next_service_months'))
            ->distinct()
            ->pluck('service_visits.vehicle_id');

        Vehicle::query()->whereIn('id', $vehicleIds)->with('currentOwnership.user')->each(function (Vehicle $vehicle) use (&$sent): void {
            /** @var Ownership|null $ownership */
            $ownership = $vehicle->currentOwnership;
            /** @var User|null $owner */
            $owner = $ownership?->user;

            if ($owner === null) {
                return;
            }

            foreach (UpcomingServices::forVehicle($vehicle) as $row) {
                if ($row['status'] === 'ok') {
                    continue;
                }

                $inserted = DB::table('service_reminders')->insertOrIgnore([
                    'service_item_id' => $row['item_id'],
                    'user_id' => $owner->getKey(),
                    'sent_at' => now(),
                ]);

                if ($inserted > 0) {
                    $owner->notify(new ServiceDue($vehicle, $row));
                    $sent++;
                }
            }
        });

        $this->info("Eslatmalar: {$sent}");

        return self::SUCCESS;
    }
}
