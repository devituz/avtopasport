<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\AuditLogger;
use App\Support\PlateNormalizer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Davlat raqamini almashtirish: eski raqam tarixda qoladi (valid_to), yangisi joriy bo'ladi.
 */
final class ChangePlate
{
    public function handle(User $actor, Vehicle $v, string $plate): VehiclePlate
    {
        $plate = PlateNormalizer::normalize($plate);

        if (! PlateNormalizer::isValid($plate)) {
            throw new DomainException(PlateNormalizer::formatMessage());
        }

        try {
            return $this->change($actor, $v, $plate);
        } catch (UniqueConstraintViolationException $e) {
            // Poyga: tekshiruvdan keyin boshqa so'rov shu raqamni egallab ulgurgan.
            if (PlateNormalizer::isActivePlateViolation($e)) {
                throw new DomainException(PlateNormalizer::takenMessage());
            }

            throw $e;
        }
    }

    private function change(User $actor, Vehicle $v, string $plate): VehiclePlate
    {
        return DB::transaction(static function () use ($actor, $v, $plate): VehiclePlate {
            Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            /** @var VehiclePlate|null $current */
            $current = $v->plates()->whereNull('valid_to')->lockForUpdate()->first();

            if ($current !== null && $current->plate === $plate) {
                throw new DomainException(__('Bu raqam allaqachon joriy raqam sifatida turibdi.'));
            }

            if (PlateNormalizer::isTakenByAnother($plate, $v->getKey())) {
                throw new DomainException(PlateNormalizer::takenMessage());
            }

            $today = now()->toDateString();

            if ($current !== null) {
                $current->update(['valid_to' => $today]);
            }

            $new = VehiclePlate::query()->create([
                'vehicle_id' => $v->getKey(),
                'plate' => $plate,
                'valid_from' => $today,
            ]);

            AuditLogger::log('vehicle.plate_changed', $v, ['plate' => $current?->plate], ['plate' => $plate], $actor);

            return $new;
        });
    }
}
