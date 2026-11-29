<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\VehiclePlate;
use Throwable;

/**
 * Davlat raqamini yagona ko'rinishga keltirish va uning bandligini tekshirish — bitta joyda.
 *
 * Normallashtirish: KATTA harf, bo'shliq va chiziqchalar olib tashlanadi. Boshqa belgilar (kirill harf,
 * tinish belgisi) JIM TASHLANMAYDI — ular qoladi va `App\Rules\LicensePlate` formatni rad etadi.
 */
final class PlateNormalizer
{
    public const TAKEN_MESSAGE = 'Bu davlat raqami boshqa mashinada qayd etilgan. Raqam sizniki bo\'lsa, moderatorga murojaat qiling.';

    public const FORMAT_MESSAGE = 'Davlat raqami formati noto\'g\'ri. Namuna: 01 A 123 BC';

    /** Joriy (valid_to IS NULL) raqam butun tizimda yagona — partial unique index nomi. */
    public const ACTIVE_UNIQUE_INDEX = 'vehicle_plates_active_plate_unique';

    /** Tarjima kaliti — TAKEN_MESSAGE (joriy tilda). */
    public static function takenMessage(): string
    {
        return __(self::TAKEN_MESSAGE);
    }

    /** Tarjima kaliti — FORMAT_MESSAGE (joriy tilda). */
    public static function formatMessage(): string
    {
        return __(self::FORMAT_MESSAGE);
    }

    public static function normalize(string $plate): string
    {
        $plate = (string) preg_replace('/[\s\x{00A0}\x{2010}-\x{2015}\x{2212}_\-]+/u', '', $plate);

        return mb_strtoupper($plate, 'UTF-8');
    }

    /**
     * O'zbekiston formatlari (jismoniy 01A123BC, yuridik 01123ABC) yoki boshqa (diplomatik, eski, xorijiy):
     * 5–10 ta lotin harfi/raqam, kamida bitta harf VA kamida bitta raqam.
     */
    public static function isValid(string $normalized): bool
    {
        if (preg_match('/^\d{2}[A-Z]\d{3}[A-Z]{2}$/', $normalized) === 1
            || preg_match('/^\d{2}\d{3}[A-Z]{3}$/', $normalized) === 1) {
            return true;
        }

        return preg_match('/^[A-Z0-9]{5,10}$/', $normalized) === 1
            && preg_match('/\d/', $normalized) === 1
            && preg_match('/[A-Z]/', $normalized) === 1;
    }

    /**
     * Raqam hozir boshqa mashinada joriy raqam sifatida turibdimi.
     */
    public static function isTakenByAnother(string $normalized, int|string|null $exceptVehicleId = null): bool
    {
        if ($normalized === '') {
            return false;
        }

        return VehiclePlate::query()
            ->where('plate', $normalized)
            ->whereNull('valid_to')
            ->when($exceptVehicleId !== null, static fn ($q) => $q->where('vehicle_id', '!=', $exceptVehicleId))
            ->exists();
    }

    /**
     * Poyga holati: ikki so'rov bir vaqtda bir xil raqamni yozsa, DB partial unique index'i ikkinchisini rad etadi.
     * PostgreSQL xabarida index nomi, SQLite'da ustun nomi (`vehicle_plates.plate`) bo'ladi.
     */
    public static function isActivePlateViolation(Throwable $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, self::ACTIVE_UNIQUE_INDEX) || str_contains($message, 'vehicle_plates.plate');
    }
}
