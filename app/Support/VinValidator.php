<?php

declare(strict_types=1);

namespace App\Support;

/**
 * VIN (ISO 3779) tekshiruvi.
 */
final class VinValidator
{
    private const TRANSLITERATION = [
        'A' => 1, 'B' => 2, 'C' => 3, 'D' => 4, 'E' => 5, 'F' => 6, 'G' => 7, 'H' => 8,
        'J' => 1, 'K' => 2, 'L' => 3, 'M' => 4, 'N' => 5, 'P' => 7, 'R' => 9,
        'S' => 2, 'T' => 3, 'U' => 4, 'V' => 5, 'W' => 6, 'X' => 7, 'Y' => 8, 'Z' => 9,
    ];

    private const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

    /**
     * Bo'shliq va tirelarni olib tashlaydi, katta harfga o'tkazadi.
     */
    public static function normalize(string $vin): string
    {
        // VIN'da I, O, Q harflari bo'lmaydi (ISO 3779): ular deyarli doim 1/0 ni adashib yozish — tuzatamiz.
        return strtr(strtoupper((string) preg_replace('/[\s\-]+/u', '', trim($vin))), ['I' => '1', 'O' => '0', 'Q' => '0']);
    }

    /**
     * 17 belgi, faqat [A-HJ-NPR-Z0-9] (I, O, Q yo'q).
     */
    public static function isValid(string $vin): bool
    {
        return preg_match('/^[A-HJ-NPR-Z0-9]{17}$/', self::normalize($vin)) === 1;
    }

    /**
     * ISO 3779 / NA tizimi bo'yicha 9-belgi (check digit). Faqat ogohlantirish uchun ishlatiladi.
     */
    /**
     * 9-belgi (nazorat raqami) faqat Shimoliy Amerika bozori VIN'larida majburiy (WMI birinchi belgisi 1–5).
     * O'zbekistonda yig'ilgan (XWB…) va ko'p Osiyo/Yevropa VIN'larida u nazorat raqami emas — ogohlantirish berilmaydi.
     */
    public static function checkDigitApplies(string $vin): bool
    {
        $vin = self::normalize($vin);

        return self::isValid($vin) && in_array($vin[0], ['1', '2', '3', '4', '5'], true);
    }

    /**
     * Foydalanuvchiga "nazorat belgisi mos emas" ogohlantirishi ko'rsatilsinmi.
     */
    public static function checkDigitWarning(string $vin): bool
    {
        return self::checkDigitApplies($vin) && ! self::checkDigitMatches($vin);
    }

    public static function checkDigitMatches(string $vin): bool
    {
        $vin = self::normalize($vin);

        if (! self::isValid($vin)) {
            return false;
        }

        $sum = 0;

        for ($i = 0; $i < 17; $i++) {
            $char = $vin[$i];
            $value = ctype_digit($char) ? (int) $char : self::TRANSLITERATION[$char];
            $sum += $value * self::WEIGHTS[$i];
        }

        $remainder = $sum % 11;
        $expected = $remainder === 10 ? 'X' : (string) $remainder;

        return $vin[8] === $expected;
    }
}
