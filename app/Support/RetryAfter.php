<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Limit (429) xabarlari uchun kutish vaqtini odam o'qiydigan ko'rinishga keltiradi.
 */
final class RetryAfter
{
    /**
     * 45 → "45 soniyadan", 1300 → "22 daqiqadan" (yuqoriga yaxlitlanadi — foydalanuvchi ertaroq urinib qolmasin).
     */
    public static function human(int $seconds): string
    {
        $seconds = max(1, $seconds);

        if ($seconds < 60) {
            return self::choice(':count soniyadan', $seconds);
        }

        return self::choice(':count daqiqadan', (int) ceil($seconds / 60));
    }

    public static function message(int $seconds): string
    {
        $key = "Juda ko'p urinish. :time keyin qayta urinib ko'ring.";
        $time = self::human($seconds);

        return self::hasTranslator() ? __($key, ['time' => $time]) : str_replace(':time', $time, $key);
    }

    private static function choice(string $key, int $count): string
    {
        // Ilovasiz (toza Unit test) — o'zbekcha kalitning o'zi.
        return self::hasTranslator()
            ? trans_choice($key, $count, ['count' => $count])
            : str_replace(':count', (string) $count, $key);
    }

    private static function hasTranslator(): bool
    {
        return function_exists('app') && app()->bound('translator');
    }
}
