<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * O'zbekiston telefon raqamini "+998XXXXXXXXX" ko'rinishiga keltiradi.
 */
final class PhoneNormalizer
{
    public static function normalize(string $phone): string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);

        if (strlen($digits) === 9) {
            $digits = '998'.$digits;
        }

        if (preg_match('/^998\d{9}$/', $digits) !== 1) {
            throw new InvalidArgumentException(__("Telefon raqami noto'g'ri. Namuna: +998 90 123 45 67"));
        }

        return '+'.$digits;
    }

    /**
     * Ko'rsatish uchun yagona ko'rinish: "+998 90 123 45 67" (UI'ning hamma joyida bir xil).
     * Raqam noto'g'ri bo'lsa — o'zgartirmasdan qaytadi (ma'lumot yo'qolmasin), bo'sh bo'lsa — ''.
     */
    public static function display(?string $phone): string
    {
        if ($phone === null || trim($phone) === '') {
            return '';
        }

        try {
            $d = substr(self::normalize($phone), 1);
        } catch (InvalidArgumentException) {
            return trim($phone);
        }

        return sprintf('+%s %s %s %s %s', substr($d, 0, 3), substr($d, 3, 2), substr($d, 5, 3), substr($d, 8, 2), substr($d, 10, 2));
    }

    public static function isValid(string $phone): bool
    {
        try {
            self::normalize($phone);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
