<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Models\Workshop;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Usta egasidan olgan kodni kiritadi → shu ustaxona uchun 24 soatlik grant.
 */
final class RedeemGrantCode
{
    public const GRANT_TTL_HOURS = 24;

    public function handle(User $mechanic, Workshop $w, Vehicle $v, string $code): VehicleAccessGrant
    {
        $code = (string) preg_replace('/\D+/', '', $code);

        if (strlen($code) !== 6) {
            throw new DomainException(__("Kod 6 ta raqamdan iborat bo'lishi kerak."));
        }

        if (! $w->isOperational()) {
            throw new DomainException(__("Ustaxona to'xtatilgan yoki bloklangan."));
        }

        if ($mechanic->roleIn($w) === null) {
            throw new DomainException(__("Siz bu ustaxonaning faol a'zosi emassiz."));
        }

        return DB::transaction(static function () use ($mechanic, $w, $v, $code): VehicleAccessGrant {
            /** @var VehicleAccessGrant|null $grant */
            $grant = VehicleAccessGrant::query()
                ->where('vehicle_id', $v->getKey())
                ->where('code_hash', IssueGrantCode::hashCode($code))
                ->whereNull('redeemed_at')
                ->whereNull('revoked_at')
                ->where('code_expires_at', '>', now())
                ->lockForUpdate()
                ->first();

            $owner = $v->currentOwner();

            if ($grant === null || $owner === null || (int) $grant->getAttribute('granted_by_user_id') !== (int) $owner->getKey()) {
                throw new DomainException(__("Kod noto'g'ri yoki muddati o'tgan."));
            }

            $grant->update([
                'workshop_id' => $w->getKey(),
                'redeemed_at' => now(),
                'expires_at' => now()->addHours(self::GRANT_TTL_HOURS),
            ]);

            AuditLogger::log('grant.redeemed', $grant, null, [
                'vehicle_id' => $v->getKey(),
                'workshop_id' => $w->getKey(),
                'expires_at' => $grant->expires_at,
            ], $mechanic);

            return $grant;
        });
    }
}
