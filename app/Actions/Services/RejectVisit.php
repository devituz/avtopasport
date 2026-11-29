<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Workshop;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * submitted → draft (sabab bilan qaytarish).
 */
final class RejectVisit
{
    public function handle(User $admin, ServiceVisit $visit, string $reason): ServiceVisit
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new DomainException(__('Qaytarish sababini kiriting.'));
        }

        return DB::transaction(static function () use ($admin, $visit, $reason): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== VisitStatus::Submitted || ! $locked->status->canTransitionTo(VisitStatus::Draft)) {
                throw new DomainException(__('Faqat yuborilgan tashrifni qaytarish mumkin.'));
            }

            /** @var Workshop $workshop */
            $workshop = $locked->workshop()->firstOrFail();

            if ($admin->roleIn($workshop) !== WorkshopRole::Admin) {
                throw new DomainException(__('Tashrifni faqat ustaxona admini qaytara oladi.'));
            }

            $locked->update([
                'status' => VisitStatus::Draft,
                'rejected_reason' => mb_substr($reason, 0, 2000),
                'submitted_at' => null,
            ]);

            AuditLogger::log('visit.rejected', $locked, ['status' => VisitStatus::Submitted], [
                'status' => VisitStatus::Draft,
                'reason' => $reason,
            ], $admin);

            $visit->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }
}
