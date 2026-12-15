<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Narxlar (so'm). Pilot — hammasi 0 (bepul); super admin «Narxlar» sahifasida o'zgartiradi.
 *  - bank_report: bank / lizing / sug'urta uchun 1 VIN = 1 hisobot;
 *  - premium: xaridor uchun Premium hisobot (PDF sertifikat, 30 kunlik havola).
 * Ustaxona va mashina egasi uchun xizmat doim bepul — bu yerda narxi yo'q.
 */
final class Pricing
{
    public const BANK_REPORT = 'price.bank_report';

    public const PREMIUM = 'price.premium';

    public const MAX = 100_000_000;

    private const CACHE_KEY = 'settings.pricing';

    /**
     * @return array{bank_report: int, premium: int}
     */
    public static function all(): array
    {
        /** @var array{bank_report: int, premium: int} */
        return Cache::remember(self::CACHE_KEY, 3600, static function (): array {
            $rows = DB::table('settings')->whereIn('key', [self::BANK_REPORT, self::PREMIUM])->pluck('value', 'key');

            return [
                'bank_report' => (int) ($rows[self::BANK_REPORT] ?? 0),
                'premium' => (int) ($rows[self::PREMIUM] ?? 0),
            ];
        });
    }

    public static function set(int $bankReport, int $premium): void
    {
        $now = now();
        foreach ([self::BANK_REPORT => $bankReport, self::PREMIUM => $premium] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => (string) max(0, min(self::MAX, $value)), 'updated_at' => $now, 'created_at' => $now]);
        }

        Cache::forget(self::CACHE_KEY);
    }
}
