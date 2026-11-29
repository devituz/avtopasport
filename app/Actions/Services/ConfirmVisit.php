<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\VisitConfirmed;
use App\Support\AuditLogger;
use App\Support\OdometerGuard;
use Illuminate\Support\Facades\DB;

/**
 * submitted → confirmed (IMMUTABLE). Admin = yaratuvchi bo'lsa `self_confirmed=true`. Egasiga bildirishnoma.
 */
final class ConfirmVisit
{
    public function handle(User $admin, ServiceVisit $visit): ServiceVisit
    {
        return DB::transaction(static function () use ($admin, $visit): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== VisitStatus::Submitted || ! $locked->status->canTransitionTo(VisitStatus::Confirmed)) {
                throw new DomainException(__('Faqat yuborilgan tashrifni tasdiqlash mumkin.'));
            }

            /** @var Workshop $workshop */
            $workshop = $locked->workshop()->firstOrFail();

            if ($admin->roleIn($workshop) !== WorkshopRole::Admin) {
                throw new DomainException(__('Tashrifni faqat ustaxona admini tasdiqlay oladi.'));
            }

            /** @var Vehicle $vehicle */
            $vehicle = $locked->vehicle()->firstOrFail();

            $selfConfirmed = (int) $locked->created_by_user_id === (int) $admin->getKey();
            // Yuborilgandan keyin boshqa yozuvlar tasdiqlangan bo'lishi mumkin — probeg qayta tekshiriladi.
            $anomaly = $locked->odometer_anomaly
                || OdometerGuard::isAnomalous($vehicle, $locked->visit_date, $locked->odometer_km, (int) $locked->getKey());

            $locked->update([
                'status' => VisitStatus::Confirmed,
                'confirmed_by_user_id' => $admin->getKey(),
                'confirmed_at' => now(),
                'self_confirmed' => $selfConfirmed,
                'odometer_anomaly' => $anomaly,
            ]);

            AuditLogger::log('visit.confirmed', $locked, ['status' => VisitStatus::Submitted], [
                'status' => VisitStatus::Confirmed,
                'self_confirmed' => $selfConfirmed,
                'odometer_anomaly' => $anomaly,
            ], $admin);

            $vehicle->currentOwner()?->notify(new VisitConfirmed($locked));

            $visit->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
