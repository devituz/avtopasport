<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OwnershipStatus;
use App\Models\Ownership;
use App\Models\ShareLink;
use App\Models\Vehicle;
use App\Support\Seo;
use App\Support\ShareOgImage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * robots.txt, sitemap.xml va xaridor havolasining dinamik OG rasmi.
 */
final class SeoController extends Controller
{
    /** Indekslanmaydigan bo'limlar (barcha bot'lar uchun). */
    private const PRIVATE_PATHS = ['/garage', '/admin', '/workshop', '/evidence', '/vehicle-photos', '/livewire'];

    /** Faqat havola oldindan ko'rinishi uchun ochiq (token URL'da; sahifalarning o'zi noindex). */
    private const PREVIEW_PATHS = ['/s/', '/og/'];

    /** Havola oldindan ko'rinishini yasaydigan bot'lar — ularga /s/ va /og/ ochiq (X/Twitterbot robots.txt'ga amal qiladi). */
    private const PREVIEW_BOTS = ['Twitterbot', 'facebookexternalhit', 'Facebot', 'TelegramBot', 'WhatsApp', 'LinkedInBot', 'Slackbot', 'Discordbot'];

    public function robots(): Response
    {
        $lines = ['# AvtoPasport', 'User-agent: *', 'Allow: /'];

        foreach ([...self::PRIVATE_PATHS, '/s/', '/v/', '/og/'] as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        $lines[] = '';

        foreach (self::PREVIEW_BOTS as $bot) {
            $lines[] = 'User-agent: '.$bot;
        }

        $lines[] = 'Allow: /';

        foreach (self::PREVIEW_PATHS as $path) {
            $lines[] = 'Allow: '.$path;
        }

        foreach ([...self::PRIVATE_PATHS, '/v/'] as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        $lines[] = '';
        $lines[] = 'Sitemap: '.Seo::absolute('/sitemap.xml');

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    public function sitemap(): Response
    {
        $lastmod = self::lastModified();
        $alternates = Seo::landingAlternates();
        $alternates = $alternates === [] ? [] : $alternates + ['x-default' => $alternates[Seo::DEFAULT_LOCALE]];

        $entries = [
            ['loc' => Seo::landingUrl('uz'), 'priority' => '1.0', 'changefreq' => 'weekly', 'alternates' => $alternates],
        ];

        if (isset($alternates['ru'])) {
            $entries[] = ['loc' => $alternates['ru'], 'priority' => '0.9', 'changefreq' => 'weekly', 'alternates' => $alternates];
        }

        foreach (['register' => '0.4', 'login' => '0.3'] as $name => $priority) {
            if (Route::has($name)) {
                $entries[] = ['loc' => Seo::absolute(route($name, absolute: false)), 'priority' => $priority, 'changefreq' => 'monthly', 'alternates' => []];
            }
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>'];
        $xml[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">';

        foreach ($entries as $entry) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>'.e($entry['loc']).'</loc>';

            foreach ($entry['alternates'] as $lang => $href) {
                $xml[] = '    <xhtml:link rel="alternate" hreflang="'.e($lang).'" href="'.e($href).'"/>';
            }

            $xml[] = '    <lastmod>'.$lastmod.'</lastmod>';
            $xml[] = '    <changefreq>'.$entry['changefreq'].'</changefreq>';
            $xml[] = '    <priority>'.$entry['priority'].'</priority>';
            $xml[] = '  </url>';
        }

        $xml[] = '</urlset>';

        return response(implode("\n", $xml)."\n", 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Xaridor havolasi OG rasmi. Ko'rishlar soni (view_count) OSHMAYDI — bu sahifa ko'rilishi emas.
     * Havola yo'q / bekor qilingan / muddati o'tgan / egasi almashgan — umumiy statik rasm (hech narsa oshkor qilinmaydi).
     */
    public function shareImage(Request $request, string $token): Response|BinaryFileResponse
    {
        $locale = Seo::requestLocale($request);
        $vehicle = self::activeVehicle($token);

        if ($vehicle === null) {
            return self::fallbackImage($locale);
        }

        try {
            [, $summary] = PublicShareController::report($vehicle);
            $bytes = ShareOgImage::render($vehicle, PublicShareController::previewStats($summary), $locale);
        } catch (Throwable $e) {
            Log::warning('OG rasm yasalmadi', ['vehicle' => $vehicle->public_id, 'error' => $e->getMessage()]);

            return self::fallbackImage($locale);
        }

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private static function activeVehicle(string $token): ?Vehicle
    {
        if (preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token) !== 1) {
            return null;
        }

        /** @var ShareLink|null $link */
        $link = ShareLink::query()->where('token_hash', ShareLink::hashToken($token))->first();

        if ($link === null || ! $link->isActive()) {
            return null;
        }

        // ResolveShareLink bilan bir xil qoida: havolani yaratgan odam hali ham egasi bo'lishi kerak.
        $ownerStillActive = Ownership::query()
            ->where('vehicle_id', $link->vehicle_id)
            ->where('user_id', $link->getAttribute('created_by_user_id'))
            ->whereNull('ended_at')
            ->whereIn('status', [OwnershipStatus::PendingVerification->value, OwnershipStatus::Active->value])
            ->exists();

        return $ownerStillActive ? $link->vehicle()->first() : null;
    }

    private static function fallbackImage(string $locale): BinaryFileResponse
    {
        $file = public_path('images/og/'.($locale === 'ru' ? 'avtopasport-og-ru.jpg' : 'avtopasport-og.jpg'));

        return response()->file($file, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=300',
            'X-Robots-Tag' => 'noindex',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * Ommaviy sahifalar oxirgi marta qachon o'zgargani: frontend build manifesti (har deploy'da yangilanadi) va SEO matnlari.
     */
    private static function lastModified(): string
    {
        $times = array_filter(array_map(
            static fn (string $path): int => is_file($path) ? (int) filemtime($path) : 0,
            [
                public_path('build/manifest.json'),
                resource_path('views/app.blade.php'),
                lang_path('seo/uz.json'),
                lang_path('seo/ru.json'),
            ],
        ));

        return date('Y-m-d', $times === [] ? time() : max($times));
    }
}
