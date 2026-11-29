<?php

declare(strict_types=1);

namespace App\Actions\Disputes;

use App\Enums\DisputeStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Workshop;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Ustaxona admini nizoga javob yozadi (open → workshop_responded).
 */
final class RespondDispute
{
    public function handle(User $admin, Dispute $d, string $response): Dispute
    {
        $response = trim($response);

        if ($response === '') {
            throw new DomainException(__('Javob matnini kiriting.'));
        }

        return DB::transaction(static function () use ($admin, $d, $response): Dispute {
            /** @var Dispute $dispute */
            $dispute = Dispute::query()->whereKey($d->getKey())->lockForUpdate()->firstOrFail();

            if ($dispute->status !== DisputeStatus::Open) {
                throw new DomainException(__('Bu nizoga allaqachon javob berilgan yoki u hal qilingan.'));
            }

            /** @var ServiceVisit $visit */
            $visit = $dispute->visit()->firstOrFail();
            /** @var Workshop $workshop */
            $workshop = $visit->workshop()->firstOrFail();

            if ($admin->roleIn($workshop) !== WorkshopRole::Admin) {
                throw new DomainException(__('Nizoga faqat shu ustaxona admini javob bera oladi.'));
            }

            $dispute->update([
                'workshop_response' => mb_substr($response, 0, 5000),
                'status' => DisputeStatus::WorkshopResponded,
            ]);

            AuditLogger::log('dispute.responded', $dispute, ['status' => DisputeStatus::Open], [
                'status' => DisputeStatus::WorkshopResponded,
                'workshop_response' => $dispute->getAttribute('workshop_response'),
            ], $admin);

            $d->setRawAttributes($dispute->getAttributes(), true);

            return $dispute;
        });
    }
}
