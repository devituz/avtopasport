<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

use App\Enums\VisitStatus;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Models\Workshop;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Mashina tarixi (chaqiruvchi avval self::allowed() — VehiclePolicy::viewHistoryIn ni tekshiradi).
 * Boshqa ustaxonalarning qoralamalari hech qachon ko'rsatilmaydi.
 */
final class VehicleHistory
{
    /**
     * Joriy tenant (ustaxona) nomidan tarixni ko'rish mumkinmi. Tenant yo'q bo'lsa — yo'q.
     * Boshqa ustaxonaga berilgan grant bu yerda hisoblanmaydi (VehiclePolicy::viewHistoryIn).
     */
    public static function allowed(Vehicle $vehicle, ?Workshop $workshop = null): bool
    {
        $workshop ??= Filament::getTenant() instanceof Workshop ? Filament::getTenant() : null;

        return $workshop !== null && Gate::allows('viewHistoryIn', [$vehicle, $workshop]);
    }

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
     * FR-6.3: "O'z ustaxonasi yaratgan tashriflarni ustaxona har doim ko'radi" — grant'siz (tarix yopiq) holatda
     * ham faqat SHU ustaxonaning yozuvlari (qoralamalar bilan). Boshqa ustaxonalarniki hech qachon qaytmaydi.
     *
     * @return Collection<int, ServiceVisit>
     */
    public static function ownVisits(Vehicle $vehicle, Workshop $workshop, int $limit = 100): Collection
    {
        return ServiceVisit::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->where('workshop_id', $workshop->getKey())
            ->with(['workshop', 'creator', 'items', 'evidence', 'disputes', 'correction'])
            ->orderByDesc('visit_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Mashinaning oxirgi tasdiqlangan probegi. `$onlyWorkshop` berilsa — faqat shu ustaxonadagi yozuvlardan
     * (tarix yopiq bo'lganda boshqa ustaxonalar ma'lumoti sizib chiqmasligi uchun).
     */
    public static function lastConfirmedKm(Vehicle $vehicle, ?Workshop $onlyWorkshop = null): ?int
    {
        $km = ServiceVisit::query()
            ->where('vehicle_id', $vehicle->getKey())
            ->when($onlyWorkshop !== null, static fn (Builder $q) => $q->where('workshop_id', $onlyWorkshop?->getKey()))
            ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])
            ->max('odometer_km');

        return $km === null ? null : (int) $km;
    }
}
