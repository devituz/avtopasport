<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\VisitStatus;
use App\Models\Vehicle;
use Carbon\CarbonInterface;

/**
 * Probeg nazorati (FR-5.6): yangi yozuv km'i shu sanagacha bo'lgan tasdiqlangan yozuvlardan kam bo'lsa — anomaliya.
 */
final class OdometerGuard
{
    public static function isAnomalous(Vehicle $v, CarbonInterface $date, int $km, ?int $ignoreVisitId = null): bool
    {
        $maxBefore = $v->visits()
            ->whereIn('status', [VisitStatus::Confirmed->value, VisitStatus::Disputed->value])
            ->whereDate('visit_date', '<=', $date->toDateString())
            ->when($ignoreVisitId !== null, static fn ($q) => $q->whereKeyNot($ignoreVisitId))
            ->max('odometer_km');

        return $maxBefore !== null && $km < (int) $maxBefore;
    }
}
