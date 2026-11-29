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
use App\Models\Workshop;
use App\Notifications\DisputeResolved;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Moderator nizoni hal qiladi: `rejected` (yozuv to'g'ri) yoki `upheld` (ustaxona tuzatish kiritishi kerak).
 * Ikkala holatda tashrif disputed → confirmed; nizo tarixi saqlanadi.
 */
final class ResolveDispute
{
    public function handle(User $moderator, Dispute $d, DisputeStatus $result, string $note): Dispute
    {
        if (! in_array($result, [DisputeStatus::Upheld, DisputeStatus::Rejected], true)) {
            throw new DomainException(__('Nizo natijasi faqat "asosli" yoki "rad etildi" bo\'lishi mumkin.'));
        }

        $note = trim($note);

        if ($note === '') {
            throw new DomainException(__('Qaror izohini kiriting.'));
        }

        return DB::transaction(static function () use ($moderator, $d, $result, $note): Dispute {
            /** @var Dispute $dispute */
            $dispute = Dispute::query()->whereKey($d->getKey())->lockForUpdate()->firstOrFail();

            if (! $dispute->isOpen()) {
                throw new DomainException(__('Bu nizo allaqachon hal qilingan.'));
            }

            $oldStatus = $dispute->status;

            /** @var ServiceVisit $visit */
            $visit = ServiceVisit::query()->whereKey($dispute->service_visit_id)->lockForUpdate()->firstOrFail();

            $dispute->update([
                'status' => $result,
                'resolution_note' => mb_substr($note, 0, 5000),
                'resolved_by_user_id' => $moderator->getKey(),
                'resolved_at' => now(),
            ]);

            AuditLogger::log('dispute.resolved', $dispute, ['status' => $oldStatus], [
                'status' => $result,
                'resolution_note' => $dispute->getAttribute('resolution_note'),
            ], $moderator);

            $hasOtherOpen = Dispute::query()
                ->where('service_visit_id', $visit->getKey())
                ->whereKeyNot($dispute->getKey())
                ->whereIn('status', [DisputeStatus::Open->value, DisputeStatus::WorkshopResponded->value])
                ->exists();

            if (! $hasOtherOpen && $visit->status === VisitStatus::Disputed && $visit->status->canTransitionTo(VisitStatus::Confirmed)) {
                $visit->update(['status' => VisitStatus::Confirmed]);

                AuditLogger::log('visit.dispute_closed', $visit, ['status' => VisitStatus::Disputed], [
                    'status' => VisitStatus::Confirmed,
                    'dispute_result' => $result,
                ], $moderator);
            }

            /** @var Workshop $workshop */
            $workshop = $visit->workshop()->firstOrFail();
            $recipients = $workshop->users()
                ->wherePivot('active', true)
                ->wherePivot('role', WorkshopRole::Admin->value)
                ->get();

            $opener = $dispute->opener()->first();

            if ($opener !== null && ! $recipients->contains($opener)) {
                $recipients->push($opener);
            }

            Notification::send($recipients, new DisputeResolved($dispute));

            $d->setRawAttributes($dispute->getAttributes(), true);

            return $dispute;
        });
    }
}
