<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Egasi yo'q (`unclaimed`) pasportni o'ziga biriktirish (FR-3.2).
 */
final class ClaimVehicle
{
    public function handle(User $owner, Vehicle $v): Ownership
    {
        try {
            return DB::transaction(static function () use ($owner, $v): Ownership {
                /** @var Vehicle $vehicle */
                $vehicle = Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

                if (! $vehicle->isUnclaimed() || $vehicle->currentOwnership()->exists()) {
                    throw new DomainException("Bu mashinaning egasi bor. Egalik da'vosini moderator orqali yuboring.");
                }

                $ownership = Ownership::query()->create([
                    'vehicle_id' => $vehicle->getKey(),
                    'user_id' => $owner->getKey(),
                    'status' => OwnershipStatus::PendingVerification,
                    'started_at' => now(),
                ]);

                $vehicle->update(['status' => VehicleStatus::Claimed]);

                AuditLogger::log('ownership.claimed', $ownership, null, [
                    'vehicle_id' => $vehicle->getKey(),
                    'user_id' => $owner->getKey(),
                    'status' => $ownership->status,
                ], $owner);

                AuditLogger::log('vehicle.status_changed', $vehicle, ['status' => VehicleStatus::Unclaimed], ['status' => VehicleStatus::Claimed], $owner);

                $v->setRawAttributes($vehicle->getAttributes(), true);

                return $ownership;
            });
        } catch (UniqueConstraintViolationException) {
            throw new DomainException('Bu mashinaga allaqachon egalik biriktirilgan.');
        }
    }
}
