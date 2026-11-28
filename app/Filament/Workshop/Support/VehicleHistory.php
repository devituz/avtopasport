<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

use App\Enums\VisitStatus;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Mashina tarixi (chaqiruvchi avval VehiclePolicy::viewHistory ni tekshiradi).
 * Boshqa ustaxonalarning qoralamalari hech qachon ko'rsatilmaydi.
 */
final class VehicleHistory
{
    /**
     * @return Collection<int, ServiceVisit>
     */
    public static function visits(Vehicle $vehicle, ?Workshop $workshop, int $limit = 100): Collection
    {
        return ServiceVisit::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->where(static function (Builder $q) use ($workshop): void {
                $q->where('status', '!=', VisitStatus::Draft->value);

                if ($workshop !== null) {
                    $q->orWhere('workshop_id', $workshop->getKey());
                }
            })
            ->with(['workshop', 'creator', 'items', 'evidence', 'disputes', 'correction'])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Mashinaning oxirgi tasdiqlangan probegi.
     */
    public static function lastConfirmedKm(Vehicle $vehicle): ?int
    {
        $km = ServiceVisit::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])
            ->max('odometer_km');

        return $km === null ? null : (int) $km;
    }
}
