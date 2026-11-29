<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Support;

/**
 * TrustScore flag'larining o'zbekcha izohlari.
 */
final class TrustFlags
{
    public static function label(string $flag): string
    {
        return match ($flag) {
            'workshop_unverified' => __('Ustaxona tasdiqlanmagan'),
            'workshop_blocked' => __('Ustaxona bloklangan'),
            'self_confirmed' => __("Yaratuvchining o'zi tasdiqlagan"),
            'not_confirmed' => __('Hali tasdiqlanmagan'),
            'no_owner_ack' => __('Egasi tasdiqlamagan'),
            'no_evidence' => __("Dalil (surat/chek) yo'q"),
            'entered_late' => __('Kech kiritilgan (30 kundan keyin)'),
            'odometer_anomaly' => __('Probeg anomaliyasi'),
            'open_dispute' => __('Ochiq nizo bor'),
            'dispute_rejected' => __("Nizo rad etilgan (yozuv to'g'ri)"),
            'dispute_upheld' => __('Nizo qanoatlantirilgan'),
            'corrected' => __('Tuzatish kiritilgan'),
            default => $flag,
        };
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
