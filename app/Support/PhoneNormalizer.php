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
            throw new InvalidArgumentException(__("Telefon raqami noto'g'ri. Format: +998XXXXXXXXX"));
        }

        return '+'.$digits;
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
