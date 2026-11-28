<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

/**
 * Sonlarni "102 000" ko'rinishida formatlash (intl kengaytmasiga bog'liq emas).
 */
final class Fmt
{
    public static function number(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '—';
        }

        return number_format((float) $value, 0, '.', ' ');
    }

    public static function decimal(mixed $value): string
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return '—';
        }

        $formatted = number_format((float) $value, 2, '.', ' ');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
