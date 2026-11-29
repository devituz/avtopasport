<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Mashina rasmi: yo'llar va imzolangan URL'lar (vehicles.photo.show).
 *
 * Fayllar `evidence` diskida (prod'da `evidence` Docker volume'i): `vehicle-photos/{public_id}/{ulid}.webp`
 * va `…-thumb.webp`. Public disk ishlatilmaydi. URL'da faqat mashina public_id, variant va rasm versiyasi bor —
 * egasi haqida hech narsa yo'q. Imzo muddati soat boshiga yaxlitlanadi: bir soat ichida URL o'zgarmaydi
 * va brauzer keshi (`private, max-age=3600`) ishlaydi; rasm almashsa versiya (`v`) o'zgaradi.
 */
final class VehiclePhoto
{
    public const DISK = 'evidence';

    public const DIRECTORY = 'vehicle-photos';

    public const FULL_MAX_SIDE = 1600;

    public const THUMB_MAX_SIDE = 480;

    public const QUALITY = 82;

    public const VARIANTS = ['full', 'thumb'];

    /** Imzo kamida shuncha amal qiladi (soat boshiga yaxlitlanganda 2–3 soat). */
    public const URL_TTL_HOURS = 2;

    public static function fullPath(Vehicle $vehicle, string $ulid): string
    {
        return sprintf('%s/%s/%s.webp', self::DIRECTORY, $vehicle->public_id, $ulid);
    }

    public static function thumbPathFor(string $fullPath): string
    {
        return (string) preg_replace('/\.webp$/', '-thumb.webp', $fullPath);
    }

    public static function pathFor(Vehicle $vehicle, string $variant): ?string
    {
        $path = $vehicle->photo_path;

        if (! is_string($path) || $path === '') {
            return null;
        }

        return $variant === 'thumb' ? self::thumbPathFor($path) : $path;
    }

    /**
     * Rasm versiyasi — fayl nomidagi ULID (rasm almashsa URL ham almashadi).
     */
    public static function version(Vehicle $vehicle): ?string
    {
        $path = $vehicle->photo_path;

        return is_string($path) && $path !== '' ? pathinfo($path, PATHINFO_FILENAME) : null;
    }

    /**
     * @return array{full: string, thumb: string}|null
     */
    public static function urls(Vehicle $vehicle): ?array
    {
        $version = self::version($vehicle);

        if ($version === null) {
            return null;
        }

        $expires = Carbon::now()->addHours(self::URL_TTL_HOURS)->startOfHour()->addHour();

        return [
            'full' => self::signed($vehicle, 'full', $version, $expires),
            'thumb' => self::signed($vehicle, 'thumb', $version, $expires),
        ];
    }

    private static function signed(Vehicle $vehicle, string $variant, string $version, Carbon $expires): string
    {
        return URL::temporarySignedRoute('vehicles.photo.show', $expires, [
            'vehicle' => $vehicle->public_id,
            'variant' => $variant,
            'v' => $version,
        ]);
    }
}
