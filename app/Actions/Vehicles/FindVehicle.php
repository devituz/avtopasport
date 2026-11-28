<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\PlateMasker;
use App\Support\VinValidator;

/**
 * VIN, joriy yoki eski davlat raqami bo'yicha qidiruv. Faqat o'qiydi — audit yozilmaydi.
 */
final class FindVehicle
{
    public function handle(string $query): ?Vehicle
    {
        $query = trim($query);

        if ($query === '') {
            return null;
        }

        $vin = VinValidator::normalize($query);

        if (strlen($vin) === 17) {
            /** @var Vehicle|null $byVin */
            $byVin = Vehicle::query()->where('vin', $vin)->first();

            if ($byVin !== null) {
                return $byVin;
            }
        }

        $plate = PlateMasker::normalize($query);

        if ($plate === '') {
            return null;
        }

        /** @var VehiclePlate|null $match */
        $match = VehiclePlate::query()
            ->where('plate', $plate)
            ->orderByRaw('CASE WHEN valid_to IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();

        return $match?->vehicle;
    }
}
