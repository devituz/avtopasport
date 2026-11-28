<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

use App\Enums\VehicleStatus;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ustaxona ishlay oladigan mashinalar: o'zi yaratgan, o'zida tashrifi bor, aktiv grant bergan
 * yoki (verified ustaxona uchun) egasiz pasportlar.
 */
final class AllowedVehicles
{
    /**
     * @return Builder<Vehicle>
     */
    public static function query(Workshop $workshop): Builder
    {
        $workshopId = (int) $workshop->getKey();

        return Vehicle::query()->where(static function (Builder $q) use ($workshop, $workshopId): void {
            $q->where('created_by_workshop_id', $workshopId)
                ->orWhereHas('visits', static fn (Builder $v) => $v->where('workshop_id', $workshopId))
                ->orWhereIn('id', VehicleAccessGrant::query()
                    ->active()
                    ->where('workshop_id', $workshopId)
                    ->select('vehicle_id'));

            if ($workshop->isVerified()) {
                $q->orWhere('status', VehicleStatus::Unclaimed->value);
            }
        });
    }

    public static function label(Vehicle $vehicle): string
    {
        return sprintf('%s %s %d — %s', $vehicle->brand, $vehicle->model, $vehicle->year, $vehicle->vin);
    }
}
