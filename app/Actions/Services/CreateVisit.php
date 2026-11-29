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
use Illuminate\Support\Facades\DB;

/**
 * Usta tashrif ochadi (`draft`). Ishlar ro'yxati bo'sh bo'lishi mumkin, lekin yuborishda ≥1 talab qilinadi.
 */
final class CreateVisit
{
    /**
     * @param  array{visit_date: mixed, odometer_km: mixed, workshop_note?: string|null, items?: array<int, array<string, mixed>>}  $data
     */
    public function handle(User $mechanic, Workshop $w, Vehicle $v, array $data): ServiceVisit
    {
        if (! $w->isOperational()) {
            throw new DomainException(__("Ustaxona to'xtatilgan yoki bloklangan — yangi tashrif yaratib bo'lmaydi."));
        }

        VisitData::ensureMember($mechanic, $w);

        $date = VisitData::visitDate($data['visit_date'] ?? null);
        $km = VisitData::odometer($data['odometer_km'] ?? null);
        $note = VisitData::note($data['workshop_note'] ?? null);
        $items = VisitData::items((array) ($data['items'] ?? []));

        return DB::transaction(static function () use ($mechanic, $w, $v, $date, $km, $note, $items): ServiceVisit {
            $visit = ServiceVisit::query()->create([
                'vehicle_id' => $v->getKey(),
                'workshop_id' => $w->getKey(),
                'created_by_user_id' => $mechanic->getKey(),
                'status' => VisitStatus::Draft,
                'visit_date' => $date->toDateString(),
                'odometer_km' => $km,
                'workshop_note' => $note,
            ]);

            VisitData::writeItems($visit, $items);

            AuditLogger::log('visit.created', $visit, null, [
                'vehicle_id' => $v->getKey(),
                'workshop_id' => $w->getKey(),
                'status' => VisitStatus::Draft,
                'visit_date' => $date->toDateString(),
                'odometer_km' => $km,
                'items' => VisitData::itemsForAudit($items),
            ], $mechanic);

            return $visit;
        });
    }
}
