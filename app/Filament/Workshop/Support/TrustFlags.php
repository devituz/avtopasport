<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

/**
 * TrustScore flag'larining o'zbekcha izohlari.
 */
final class TrustFlags
{
    private const LABELS = [
        'workshop_unverified' => 'Ustaxona tasdiqlanmagan',
        'workshop_blocked' => 'Ustaxona bloklangan',
        'self_confirmed' => "Yaratuvchining o'zi tasdiqlagan",
        'not_confirmed' => 'Hali tasdiqlanmagan',
        'no_owner_ack' => 'Egasi tasdiqlamagan',
        'no_evidence' => "Dalil (surat/chek) yo'q",
        'entered_late' => 'Kech kiritilgan (30 kundan keyin)',
        'odometer_anomaly' => 'Probeg anomaliyasi',
        'open_dispute' => 'Ochiq nizo bor',
        'dispute_rejected' => "Nizo rad etilgan (yozuv to'g'ri)",
        'dispute_upheld' => 'Nizo qanoatlantirilgan',
        'corrected' => 'Tuzatish kiritilgan',
    ];

    public static function label(string $flag): string
    {
        return self::LABELS[$flag] ?? $flag;
    }

    /**
     * @param  list<string>  $flags
     * @return list<string>
     */
    public static function labels(array $flags): array
    {
        return array_values(array_map(self::label(...), $flags));
    }
}
