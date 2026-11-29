<?php

declare(strict_types=1);

namespace App\Actions\Disputes;

use App\Enums\DisputeStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\DisputeOpened;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Egasi e'tiroz bildiradi (FR-5.4): sabab ≥ 10 belgi, `confirmed_at` dan 30 kun ichida. Tashrif → disputed.
 */
final class OpenDispute
{
    public const WINDOW_DAYS = 30;

    public const MIN_REASON_LENGTH = 10;

    public function handle(User $owner, ServiceVisit $visit, string $reason): Dispute
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::MIN_REASON_LENGTH) {
            throw new DomainException(__("E'tiroz sababi kamida 10 ta belgidan iborat bo'lsin."));
        }

        return DB::transaction(static function () use ($owner, $visit, $reason): Dispute {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== VisitStatus::Confirmed || ! $locked->status->canTransitionTo(VisitStatus::Disputed)) {
                throw new DomainException(__("Faqat tasdiqlangan yozuvga e'tiroz bildirish mumkin."));
            }

            if ($locked->confirmed_at === null || $locked->confirmed_at->copy()->addDays(self::WINDOW_DAYS)->isPast()) {
                throw new DomainException(__("E'tiroz muddati (tasdiqlangandan keyin 30 kun) o'tgan."));
            }

            /** @var Vehicle $vehicle */
            $vehicle = $locked->vehicle()->firstOrFail();

            if ($vehicle->currentOwner()?->getKey() !== $owner->getKey()) {
                throw new DomainException(__("Faqat mashinaning joriy egasi e'tiroz bildira oladi."));
            }

            $dispute = Dispute::query()->create([
                'service_visit_id' => $locked->getKey(),
                'opened_by_user_id' => $owner->getKey(),
                'reason' => mb_substr($reason, 0, 5000),
                'status' => DisputeStatus::Open,
            ]);

            // Ega fikrini o'zgartirdi: "Egasi tasdiqlagan" belgisi olib tashlanadi (eski qiymat auditda qoladi).
            // Nizo rad etilsa ham tasdiq o'z-o'zidan qaytmaydi — ega xohlasa qaytadan tasdiqlaydi.
            $previousAck = $locked->owner_ack_at;

            $locked->update(['status' => VisitStatus::Disputed, 'owner_ack_at' => null]);

            AuditLogger::log('dispute.opened', $dispute, null, [
                'service_visit_id' => $locked->getKey(),
                'status' => DisputeStatus::Open,
            ], $owner);

            AuditLogger::log('visit.disputed', $locked, [
                'status' => VisitStatus::Confirmed,
                'owner_ack_at' => $previousAck?->toIso8601String(),
            ], [
                'status' => VisitStatus::Disputed,
                'owner_ack_at' => null,
            ], $owner);

            /** @var Workshop $workshop */
            $workshop = $locked->workshop()->firstOrFail();
            $admins = $workshop->users()
                ->wherePivot('active', true)
                ->wherePivot('role', WorkshopRole::Admin->value)
                ->get();

            Notification::send($admins, new DisputeOpened($dispute));

            $visit->setRawAttributes($locked->getAttributes(), true);

            return $dispute;
        });
    }
}
