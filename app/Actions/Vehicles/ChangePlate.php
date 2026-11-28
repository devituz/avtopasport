<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\AuditLogger;
use App\Support\PlateMasker;
use Illuminate\Support\Facades\DB;

/**
 * Davlat raqamini almashtirish: eski raqam tarixda qoladi (valid_to), yangisi joriy bo'ladi.
 */
final class ChangePlate
{
    public function handle(User $actor, Vehicle $v, string $plate): VehiclePlate
    {
        $plate = PlateMasker::normalize($plate);

        if (preg_match('/^[A-Z0-9]{5,12}$/', $plate) !== 1) {
            throw new DomainException("Davlat raqami noto'g'ri. Masalan: 01A123BC");
        }

        return DB::transaction(static function () use ($actor, $v, $plate): VehiclePlate {
            Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            /** @var VehiclePlate|null $current */
            $current = $v->plates()->whereNull('valid_to')->lockForUpdate()->first();

            if ($current !== null && $current->plate === $plate) {
                throw new DomainException('Bu raqam allaqachon joriy raqam sifatida turibdi.');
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
