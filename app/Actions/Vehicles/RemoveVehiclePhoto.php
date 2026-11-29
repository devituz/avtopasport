<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use App\Support\VehiclePhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Egasi mashina rasmini o'chiradi (VehiclePolicy::manage). Fayllar (asl + thumbnail) diskdan ham o'chiriladi.
 */
final class RemoveVehiclePhoto
{
    public function handle(User $owner, Vehicle $v): Vehicle
    {
        [$vehicle, $oldPath] = DB::transaction(static function () use ($owner, $v): array {
            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            if (Gate::forUser($owner)->denies('manage', $vehicle)) {
                throw new DomainException(__('Rasmni faqat mashinaning joriy egasi o‘chira oladi.'));
            }

            $oldPath = $vehicle->photo_path;

            if (! is_string($oldPath) || $oldPath === '') {
                throw new DomainException(__('Mashinada rasm yo‘q.'));
            }

            $vehicle->forceFill(['photo_path' => null])->save();

            AuditLogger::log('vehicle.photo_removed', $vehicle, ['photo' => true], ['photo' => false], $owner);

            return [$vehicle, $oldPath];
        });

        Storage::disk(VehiclePhoto::DISK)->delete([$oldPath, VehiclePhoto::thumbPathFor($oldPath)]);

        $v->setRawAttributes($vehicle->getAttributes(), true);

        return $vehicle;
    }
}
