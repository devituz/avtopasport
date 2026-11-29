<?php

declare(strict_types=1);

namespace App\Actions\Services;

use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Tasdiqlangan yoki e'tirozli yozuv uchun tuzatish (`draft`, `amends_visit_id`). Asl yozuv o'zgarmaydi.
 */
final class CreateCorrection
{
    public function __construct(private readonly CreateVisit $createVisit) {}

    /**
     * @param  array{visit_date?: mixed, odometer_km?: mixed, workshop_note?: string|null, items?: array<int, array<string, mixed>>}  $data
     */
    public function handle(User $admin, ServiceVisit $original, array $data): ServiceVisit
    {
        return DB::transaction(function () use ($admin, $original, $data): ServiceVisit {
            /** @var ServiceVisit $locked */
            $locked = ServiceVisit::query()->whereKey($original->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->isImmutable()) {
                throw new DomainException(__("Tuzatish faqat tasdiqlangan yoki e'tirozli yozuv uchun yaratiladi. Qoralamani to'g'ridan-to'g'ri tahrirlang."));
            }

            if ($locked->correction()->exists()) {
                throw new DomainException(__('Bu yozuv uchun tuzatish allaqachon yaratilgan.'));
            }

            /** @var Workshop $workshop */
            $workshop = $locked->workshop()->firstOrFail();

            if ($admin->roleIn($workshop) !== WorkshopRole::Admin) {
                throw new DomainException(__('Tuzatishni faqat ustaxona admini yarata oladi.'));
            }

            /** @var Vehicle $vehicle */
            $vehicle = $locked->vehicle()->firstOrFail();

            $data += [
                'visit_date' => $locked->visit_date->toDateString(),
                'odometer_km' => $locked->odometer_km,
            ];

            $correction = $this->createVisit->handle($admin, $workshop, $vehicle, $data);
            $correction->update(['amends_visit_id' => $locked->getKey()]);

            AuditLogger::log('visit.correction_created', $correction, null, [
                'amends_visit_id' => $locked->getKey(),
            ], $admin);

            return $correction;
        });
    }
}
