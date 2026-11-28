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
            return sprintf('%d soniyadan', $seconds);
        }

        return sprintf('%d daqiqadan', (int) ceil($seconds / 60));
    }

    public static function message(int $seconds): string
    {
        return sprintf("Juda ko'p urinish. %s keyin qayta urinib ko'ring.", self::human($seconds));
    }
}
