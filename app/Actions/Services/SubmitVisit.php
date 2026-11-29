<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\AuditLogger;
use App\Support\OdometerGuard;
use Illuminate\Support\Facades\DB;

/**
 * draft → submitted. Shu yerda `odometer_anomaly` (FR-5.6) va `entered_late` (FR-5.7) hisoblanadi.
 */
final class SubmitVisit
{
    public const LATE_ENTRY_DAYS = 30;

    public function handle(User $u, ServiceVisit $visit): ServiceVisit
    {
        return DB::transaction(static function () use ($u, $visit): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(VisitStatus::Submitted)) {
                throw new DomainException(__('Faqat qoralama holatidagi tashrifni yuborish mumkin.'));
            }

            /** @var Workshop $workshop */
            $workshop = $locked->workshop()->firstOrFail();

            if (! $workshop->isOperational()) {
                throw new DomainException(__("Ustaxona to'xtatilgan yoki bloklangan — tashrifni yuborib bo'lmaydi."));
            }

            if (! $locked->items()->exists()) {
                throw new DomainException(__('Kamida bitta bajarilgan ishni kiriting.'));
            }

            /** @var Vehicle $vehicle */
            $vehicle = $locked->vehicle()->firstOrFail();

            $anomaly = OdometerGuard::isAnomalous($vehicle, $locked->visit_date, $locked->odometer_km, (int) $locked->getKey());
            $late = self::isEnteredLate($locked);

            $locked->update([
                'status' => VisitStatus::Submitted,
                'submitted_at' => now(),
                'odometer_anomaly' => $anomaly,
                'entered_late' => $late,
                'rejected_reason' => null,
            ]);

            AuditLogger::log('visit.submitted', $locked, ['status' => VisitStatus::Draft], [
                'status' => VisitStatus::Submitted,
                'odometer_anomaly' => $anomaly,
                'entered_late' => $late,
            ], $u);

            $visit->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /**
     * created_at − visit_date > 30 kun.
     */
    public static function isEnteredLate(ServiceVisit $visit): bool
    {
        $created = ($visit->created_at ?? now())->copy()->startOfDay();
        $date = $visit->visit_date->copy()->startOfDay();

        return (int) $date->diffInDays($created, false) > self::LATE_ENTRY_DAYS;
    }
}
