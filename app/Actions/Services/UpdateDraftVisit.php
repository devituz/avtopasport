<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Qoralama tashrifni tahrirlash. `items` kaliti berilsa — ishlar ro'yxati to'liq almashtiriladi.
 */
final class UpdateDraftVisit
{
    /**
     * @param  array{visit_date?: mixed, odometer_km?: mixed, workshop_note?: string|null, items?: array<int, array<string, mixed>>}  $data
     */
    public function handle(User $u, ServiceVisit $visit, array $data): ServiceVisit
    {
        $changes = [];

        if (array_key_exists('visit_date', $data)) {
            $changes['visit_date'] = VisitData::visitDate($data['visit_date'])->toDateString();
        }

        if (array_key_exists('odometer_km', $data)) {
            $changes['odometer_km'] = VisitData::odometer($data['odometer_km']);
        }

        if (array_key_exists('workshop_note', $data)) {
            $changes['workshop_note'] = VisitData::note($data['workshop_note']);
        }

        $items = array_key_exists('items', $data) ? VisitData::items((array) $data['items']) : null;

        return DB::transaction(static function () use ($u, $visit, $changes, $items): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($visit->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== VisitStatus::Draft) {
                throw new DomainException(__('Faqat qoralama holatidagi tashrifni tahrirlash mumkin.'));
            }

            $old = [
                'visit_date' => $locked->visit_date->toDateString(),
                'odometer_km' => $locked->odometer_km,
                'workshop_note' => $locked->getAttribute('workshop_note'),
            ];

            if ($changes !== []) {
                $locked->update($changes);
            }

            $new = $changes;

            if ($items !== null) {
                $old['items'] = $locked->items()->get()->map(static fn ($i): array => [
                    'category' => $i->category,
                    'action' => $i->action,
                    'description' => $i->description,
                ])->all();

                $locked->items()->get()->each->delete();
                VisitData::writeItems($locked, $items);
                $new['items'] = VisitData::itemsForAudit($items);
            }

            if ($new !== []) {
                AuditLogger::log('visit.updated', $locked, array_intersect_key($old, $new), $new, $u);
            }

            $visit->setRawAttributes($locked->getAttributes(), true);
            $visit->unsetRelation('items');

            return $locked;
        });
    }
}
