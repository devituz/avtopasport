<?php

declare(strict_types=1);

namespace App\Actions\Access;

use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Egasi ustaxonaga ruxsat kodi beradi: 6 raqam, 10 daqiqa. Bazada faqat HMAC-SHA256 (app key) saqlanadi.
 * Avvalgi ishlatilmagan kodlar bekor qilinadi.
 */
final class IssueGrantCode
{
    public const CODE_TTL_MINUTES = 10;

    public function handle(User $owner, Vehicle $v): string
    {
        return DB::transaction(static function () use ($owner, $v): string {
            Vehicle::query()->whereKey($v->getKey())->lockForUpdate()->firstOrFail();

            if ($v->currentOwner()?->getKey() !== $owner->getKey()) {
                throw new DomainException(__('Faqat mashinaning joriy egasi ruxsat kodi bera oladi.'));
            }

            $now = now();

            VehicleAccessGrant::query()
                ->where('vehicle_id', $v->getKey())
                ->where('granted_by_user_id', $owner->getKey())
                ->whereNull('redeemed_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => $now, 'updated_at' => $now]);

            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

            $grant = VehicleAccessGrant::query()->create([
                'vehicle_id' => $v->getKey(),
                'granted_by_user_id' => $owner->getKey(),
                'code_hash' => self::hashCode($code),
                'code_expires_at' => $now->copy()->addMinutes(self::CODE_TTL_MINUTES),
            ]);

            AuditLogger::log('grant.code_issued', $grant, null, [
                'vehicle_id' => $v->getKey(),
                'code_expires_at' => $grant->code_expires_at,
            ], $owner);

            return $code;
        });
    }

    public static function hashCode(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
