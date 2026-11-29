<?php

declare(strict_types=1);

namespace App\Actions\Ownership;

use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Notifications\OwnershipRejected;
use App\Notifications\OwnershipVerified;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Moderator egalik da'vosini tasdiqlaydi (`active`, pasport `verified`) yoki rad etadi (`rejected`).
 * Natija da'vogarga bildirishnoma bo'lib boradi (rad etilganda — sabab bilan), chunki u mashina sahifasiga kira olmaydi.
 */
final class VerifyOwnership
{
    public function handle(User $moderator, Ownership $o, bool $approve, ?string $reason = null): Ownership
    {
        $reason = $reason !== null ? trim($reason) : null;

        if (! $approve && ($reason === null || $reason === '')) {
            throw new DomainException(__('Rad etish sababini kiriting.'));
        }

        return DB::transaction(static function () use ($moderator, $o, $approve, $reason): Ownership {
            /** @var Ownership $ownership */
            $ownership = Ownership::query()->whereKey($o->getKey())->lockForUpdate()->firstOrFail();

            if ($ownership->status !== OwnershipStatus::PendingVerification || $ownership->ended_at !== null) {
                throw new DomainException(__('Bu egalik da\'vosi allaqachon ko\'rib chiqilgan.'));
            }

            /** @var Vehicle $vehicle */
            $vehicle = Vehicle::query()->whereKey($ownership->vehicle_id)->lockForUpdate()->firstOrFail();
            $oldVehicleStatus = $vehicle->status;

            if ($approve) {
                $ownership->update([
                    'status' => OwnershipStatus::Active,
                    'verified_by' => $moderator->getKey(),
                    'verified_at' => now(),
                    'rejection_reason' => null,
                ]);

                $vehicle->update(['status' => VehicleStatus::Verified]);
            } else {
                $ownership->update([
                    'status' => OwnershipStatus::Rejected,
                    'verified_by' => $moderator->getKey(),
                    'verified_at' => now(),
                    'rejection_reason' => $reason,
                    'ended_at' => now(),
                ]);

                // FR-3.5: rad etilgan da'vogarning share link va grant'lari ham bekor qilinadi.
                $now = now();
                $revokedLinks = ShareLink::query()
                    ->where('vehicle_id', $vehicle->getKey())
                    ->where('created_by_user_id', $ownership->user_id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => $now, 'updated_at' => $now]);
                $revokedGrants = VehicleAccessGrant::query()
                    ->where('vehicle_id', $vehicle->getKey())
                    ->where('granted_by_user_id', $ownership->user_id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => $now, 'updated_at' => $now]);

                // Joriy ega qolmadi — pasport yana egasiz holatga qaytadi.
                if (! $vehicle->currentOwnership()->exists()) {
                    $vehicle->update(['status' => VehicleStatus::Unclaimed]);
                }
            }

            AuditLogger::log(
                $approve ? 'ownership.verified' : 'ownership.rejected',
                $ownership,
                ['status' => OwnershipStatus::PendingVerification],
                $approve
                    ? ['status' => $ownership->status, 'reason' => $reason, 'has_document' => filled($ownership->verification_doc_path)]
                    : ['status' => $ownership->status, 'reason' => $reason, 'revoked_share_links' => $revokedLinks ?? 0, 'revoked_grants' => $revokedGrants ?? 0],
                $moderator,
            );

            if ($vehicle->status !== $oldVehicleStatus) {
                AuditLogger::log('vehicle.status_changed', $vehicle, ['status' => $oldVehicleStatus], ['status' => $vehicle->status], $moderator);
            }

            $ownership->setRelation('vehicle', $vehicle);
            /** @var User|null $claimant */
            $claimant = User::query()->find($ownership->user_id);
            $claimant?->notify($approve ? new OwnershipVerified($ownership) : new OwnershipRejected($ownership));

            $o->setRawAttributes($ownership->getAttributes(), true);

            return $ownership;
        });
    }
}
