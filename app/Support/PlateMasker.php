<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Davlat raqamini xaridor uchun maskalash: "01A123BC" -> "01 A *** BC".
 */
final class PlateMasker
{
    public static function normalize(string $plate): string
    {
        return PlateNormalizer::normalize($plate);
    }

    public static function mask(?string $plate): ?string
    {
        if ($plate === null || trim($plate) === '') {
            return null;
        }

        // Maskalash faqat ko'rsatish uchun: lotin harfi/raqam bo'lmagan belgilar tashlanadi.
        $plate = (string) preg_replace('/[^A-Z0-9]+/', '', self::normalize($plate));

        // Jismoniy shaxs: 01 A 123 BC
        if (preg_match('/^(\d{2})([A-Z])(\d{3})([A-Z]{2})$/', $plate, $m) === 1) {
            return sprintf('%s %s *** %s', $m[1], $m[2], $m[4]);
        }

        // Yuridik shaxs: 01 123 ABC
        if (preg_match('/^(\d{2})(\d{3})([A-Z]{3})$/', $plate, $m) === 1) {
            return sprintf('%s *** %s', $m[1], $m[3]);
        }

        $length = strlen($plate);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return substr($plate, 0, 2).' *** '.substr($plate, -2);
    }
}
