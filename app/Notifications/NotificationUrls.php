<?php

declare(strict_types=1);

namespace App\Notifications;

/**
 * Bildirishnoma havolalari — nisbiy yo'llar (host APP_URL'ga bog'lanmaydi, ikkala panel va garajda bir xil ishlaydi).
 * Model route key'i `public_id` (HasPublicId), ustaxona tenant'i `slug`.
 */
final class NotificationUrls
{
    public static function garage(?string $fragment = null): string
    {
        return '/garage'.($fragment !== null ? '#'.$fragment : '');
    }

    public static function vehicle(string $vehiclePublicId): string
    {
        return '/garage/vehicles/'.rawurlencode($vehiclePublicId);
    }

    public static function workshop(string $slug): string
    {
        return '/workshop/'.rawurlencode($slug);
    }

    public static function workshopVisit(string $slug, string $visitPublicId): string
    {
        return self::workshop($slug).'/visits/'.rawurlencode($visitPublicId);
    }
}
