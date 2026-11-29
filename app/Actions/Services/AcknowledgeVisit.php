<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Egasi tasdiqlangan yozuvni "to'g'ri" deb belgilaydi (`owner_ack_at`).
 */
final class AcknowledgeVisit
{
    public function handle(User $owner, ServiceVisit $visit): ServiceVisit
    {
        return DB::transaction(static function () use ($owner, $visit): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== VisitStatus::Confirmed) {
                throw new DomainException(__('Faqat tasdiqlangan yozuvni belgilash mumkin.'));
            }

            /** @var Vehicle $vehicle */
            $vehicle = $locked->vehicle()->firstOrFail();

            if ($vehicle->currentOwner()?->getKey() !== $owner->getKey()) {
                throw new DomainException(__('Faqat mashinaning joriy egasi yozuvni tasdiqlay oladi.'));
            }

            if ($locked->owner_ack_at !== null) {
                throw new DomainException(__('Siz bu yozuvni allaqachon tasdiqlagansiz.'));
            }

            $locked->update(['owner_ack_at' => now()]);

            AuditLogger::log('visit.acknowledged', $locked, ['owner_ack_at' => null], ['owner_ack_at' => $locked->owner_ack_at], $owner);

            $visit->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
