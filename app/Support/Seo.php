<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Translation\MessageSelector;

/**
 * Server tomonidagi meta (title, description, canonical, robots, hreflang, Open Graph, Twitter, JSON-LD).
 *
 * Crawler'lar (Telegram, WhatsApp, Facebook, X, Google) JS'ni bajarmaydi — shuning uchun meta Inertia'ning
 * birinchi HTML javobida `app.blade.php` orqali chiqadi. Controller `withViewData(['meta' => …])` bersa o'sha,
 * aks holda `forPage()` sahifa komponenti va route bo'yicha tanlaydi.
 *
 * Matnlar `lang/seo/{uz,ru}.json` da (AppServiceProvider'ga bog'liq emas — shu klass o'zi o'qiydi).
 *
 * @phpstan-type OgImage array{url: string, type: string, width: int, height: int, alt: string}
 * @phpstan-type Meta array{
 *     lang: string,
 *     title: string,
 *     description: string,
 *     robots: string,
 *     canonical: string|null,
 *     url: string|null,
 *     og_type: string,
 *     og_title: string,
 *     og_description: string,
 *     og_locale: string,
 *     og_locale_alternate: list<string>,
 *     image: OgImage,
 *     alternates: array<string, string>,
 *     json_ld: list<array<string, mixed>>,
 *     referrer: string|null,
 * }
 */
final class Seo
{
    public const LOCALES = ['uz', 'ru'];

    public const DEFAULT_LOCALE = 'uz';

    /** Statik OG rasm versiyasi — rasm almashsa oshiriladi (ijtimoiy tarmoq keshlari yangisini olsin). */
    public const STATIC_IMAGE_VERSION = '2';

    public const ROBOTS_INDEX = 'index, follow, max-image-preview:large, max-snippet:-1';

    public const ROBOTS_PRIVATE = 'noindex, nofollow';

    private const OG_LOCALES = ['uz' => 'uz_UZ', 'ru' => 'ru_RU'];

    /** @var array<string, array<string, string>> */
    private static array $lines = [];

    /**
     * Controller meta bermagan sahifalar uchun: komponent va route bo'yicha.
     *
     * @param  array<string, mixed>  $page  Inertia sahifa obyekti (`component`, `props`, `url`)
     * @return Meta
     */
    public static function forPage(Request $request, array $page = []): array
    {
        $component = is_string($page['component'] ?? null) ? $page['component'] : '';

        return match (true) {
            $component === 'Home' => self::landing(self::landingLocale($request)),
            $component === 'Auth/Login' => self::auth('login', self::locale()),
            $component === 'Auth/Register' => self::auth('register', self::locale()),
            $request->is('s/*') => self::sharePrivateFallback(self::locale()),
            // Xato sahifasi (404, 500…): noindex, canonical yo'q — bu manzil "asl" sahifa emas.
            $component === 'Error' => ['canonical' => null, 'url' => null] + self::private($request, self::locale()),
            default => self::private($request, self::locale()),
        };
    }

    /**
     * Landing (uz: `/`, ru: `/ru` — route `home.ru` mavjud bo'lsa).
     *
     * @return Meta
     */
    public static function landing(string $locale): array
    {
        $locale = self::normalize($locale);
        $alternates = self::landingAlternates();
        $url = $alternates[$locale] ?? self::landingUrl(self::DEFAULT_LOCALE);

        return self::base($locale) + [
            'title' => self::line('landing.title', $locale),
            'description' => self::line('landing.description', $locale),
            'robots' => self::ROBOTS_INDEX,
            'canonical' => $url,
            'url' => $url,
            'og_type' => 'website',
            'og_title' => self::line('landing.og_title', $locale),
            'og_description' => self::line('landing.og_description', $locale),
            'image' => self::staticImage($locale),
            'alternates' => $alternates === [] ? [] : $alternates + ['x-default' => $alternates[self::DEFAULT_LOCALE]],
            'json_ld' => [self::landingJsonLd($locale, $url)],
            'referrer' => null,
        ];
    }

    /**
     * Kirish / ro'yxatdan o'tish: indekslanadi (sitemap'da past ustuvorlik), lekin hreflang yo'q — URL bitta.
     *
     * @param  'login'|'register'  $key
     * @return Meta
     */
    public static function auth(string $key, string $locale): array
    {
        $locale = self::normalize($locale);
        $url = self::absolute($key === 'login' ? '/login' : '/register');

        return self::base($locale) + [
            'title' => self::line($key.'.title', $locale),
            'description' => self::line($key.'.description', $locale),
            'robots' => 'index, follow',
            'canonical' => $url,
            'url' => $url,
            'og_type' => 'website',
            'og_title' => self::line($key.'.title', $locale),
            'og_description' => self::line($key.'.description', $locale),
            'image' => self::staticImage($locale),
            'alternates' => [],
            'json_ld' => [],
            'referrer' => null,
        ];
    }

    /**
     * Garaj, panellar, QR landing, xato sahifalari: indekslanmaydi. Matn — umumiy (shaxsiy ma'lumotsiz).
     *
     * @return Meta
     */
    public static function private(Request $request, string $locale): array
    {
        $locale = self::normalize($locale);
        $url = self::absolute('/'.ltrim($request->path(), '/'));

        return self::base($locale) + [
            'title' => self::line('landing.title', $locale),
            'description' => self::line('landing.description', $locale),
            'robots' => self::ROBOTS_PRIVATE,
            'canonical' => $url,
            'url' => $url,
            'og_type' => 'website',
            'og_title' => self::line('landing.og_title', $locale),
            'og_description' => self::line('landing.og_description', $locale),
            'image' => self::staticImage($locale),
            'alternates' => [],
            'json_ld' => [],
            'referrer' => null,
        ];
    }

    /**
     * Xaridor havolasi topilmadi / bekor qilingan / muddati o'tgan: umumiy matn, noindex, token URL'da — canonical yo'q.
     *
     * @return Meta
     */
    public static function sharePrivateFallback(string $locale): array
    {
        $locale = self::normalize($locale);

        return self::base($locale) + [
            'title' => self::line('landing.title', $locale),
            'description' => self::line('landing.description', $locale),
            'robots' => self::ROBOTS_PRIVATE,
            'canonical' => null,
            'url' => null,
            'og_type' => 'website',
            'og_title' => self::line('landing.og_title', $locale),
            'og_description' => self::line('landing.og_description', $locale),
            'image' => self::staticImage($locale),
            'alternates' => [],
            'json_ld' => [],
            'referrer' => 'no-referrer',
        ];
    }

    /**
     * Xaridor hisoboti (/s/{token}): boy oldindan ko'rinish, lekin noindex. Ega ismi, telefon, davlat raqami, narx — YO'Q.
     *
     * @param  array{brand?: string|null, model?: string|null, year?: int|null}  $vehicle
     * @param  array{visits_count: int, last_km: int|null, warnings: int}  $stats
     * @return Meta
     */
    public static function share(array $vehicle, array $stats, string $locale, string $imageUrl): array
    {
        $locale = self::normalize($locale);
        $name = self::vehicleName($vehicle, $locale);
        $title = self::line('share.title', $locale, ['vehicle' => $name]);
        $description = self::shareDescription($stats, $locale);

        return self::base($locale) + [
            'title' => $title,
            'description' => $description,
            'robots' => self::ROBOTS_PRIVATE,
            'canonical' => null,
            'url' => null,
            'og_type' => 'article',
            'og_title' => $title,
            'og_description' => $description,
            'image' => [
                'url' => $imageUrl,
                'type' => 'image/jpeg',
                'width' => 1200,
                'height' => 630,
                'alt' => self::line('share.image_alt', $locale, ['vehicle' => $name]),
            ],
            'alternates' => [],
            'json_ld' => [],
            'referrer' => 'no-referrer',
        ];
    }

    /**
     * @param  array{visits_count: int, last_km: int|null, warnings: int}  $stats
     */
    public static function shareDescription(array $stats, string $locale): string
    {
        $parts = [];
        $visits = $stats['visits_count'];

        $parts[] = $visits > 0
            ? self::choice('share.visits', $visits, $locale)
            : self::line('share.no_visits', $locale);

        if ($stats['last_km'] !== null) {
            $parts[] = self::line('share.last_km', $locale, ['km' => self::number($stats['last_km'])]);
        }

        if ($visits > 0) {
            $parts[] = $stats['warnings'] > 0
                ? self::choice('share.warnings', $stats['warnings'], $locale)
                : self::line('share.no_warnings', $locale);
        }

        $parts[] = self::line('share.suffix', $locale);

        return implode(' · ', $parts);
    }

    /**
     * "Chevrolet Cobalt 2019" — faqat marka, model, yil.
     *
     * @param  array{brand?: string|null, model?: string|null, year?: int|null}  $vehicle
     */
    public static function vehicleName(array $vehicle, string $locale): string
    {
        $name = trim(implode(' ', array_filter([
            trim((string) ($vehicle['brand'] ?? '')),
            trim((string) ($vehicle['model'] ?? '')),
            isset($vehicle['year']) && $vehicle['year'] > 0 ? (string) $vehicle['year'] : '',
        ], static fn (string $part): bool => $part !== '')));

        $name = (string) preg_replace('/\s+/u', ' ', $name);

        return $name === '' ? self::line('share.vehicle_fallback', $locale) : mb_strimwidth($name, 0, 60, '…');
    }

    /**
     * So'rovdagi `?lang=` (faqat ruxsat etilganlar) yoki joriy locale.
     */
    public static function requestLocale(Request $request): string
    {
        $lang = $request->query('lang');

        return is_string($lang) && in_array($lang, self::LOCALES, true) ? $lang : self::locale();
    }

    public static function locale(): string
    {
        return self::normalize(app()->getLocale());
    }

    /**
     * @return array<string, string> hreflang => mutlaq URL (ru route hali bo'lmasa — bo'sh)
     */
    public static function landingAlternates(): array
    {
        if (! Route::has('home.ru')) {
            return [];
        }

        return [
            'uz' => self::landingUrl('uz'),
            'ru' => self::landingUrl('ru'),
        ];
    }

    public static function landingUrl(string $locale): string
    {
        return $locale === 'ru' && Route::has('home.ru')
            ? self::absolute(route('home.ru', absolute: false))
            : self::absolute('/');
    }

    public static function absolute(string $path): string
    {
        $path = '/'.ltrim($path, '/');

        return self::siteUrl().($path === '/' ? '/' : rtrim($path, '/'));
    }

    public static function siteUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    public static function line(string $key, string $locale, array $replace = []): string
    {
        $line = self::lines(self::normalize($locale))[$key] ?? self::lines(self::DEFAULT_LOCALE)[$key] ?? $key;

        foreach ($replace as $name => $value) {
            $line = str_replace(':'.$name, (string) $value, $line);
        }

        return $line;
    }

    public static function choice(string $key, int $count, string $locale): string
    {
        $line = (new MessageSelector)->choose(self::line($key, $locale), $count, $locale);

        return str_replace(':count', self::number($count), $line);
    }

    public static function number(int $value): string
    {
        return number_format($value, 0, '.', ' ');
    }

    /**
     * @return OgImage
     */
    public static function staticImage(string $locale): array
    {
        $file = $locale === 'ru' ? 'avtopasport-og-ru.jpg' : 'avtopasport-og.jpg';

        return [
            'url' => self::siteUrl().'/images/og/'.$file.'?v='.self::STATIC_IMAGE_VERSION,
            'type' => 'image/jpeg',
            'width' => 1200,
            'height' => 630,
            'alt' => self::line('landing.og_image_alt', $locale),
        ];
    }

    private static function landingLocale(Request $request): string
    {
        if ($request->routeIs('home.ru')) {
            return 'ru';
        }

        return $request->routeIs('home') ? self::DEFAULT_LOCALE : self::locale();
    }

    /**
     * @return array{lang: string, og_locale: string, og_locale_alternate: list<string>}
     */
    private static function base(string $locale): array
    {
        return [
            'lang' => $locale,
            'og_locale' => self::OG_LOCALES[$locale],
            'og_locale_alternate' => array_values(array_diff(self::OG_LOCALES, [self::OG_LOCALES[$locale]])),
        ];
    }

    /**
     * Organization + WebSite + WebApplication. FAQPage va AggregateRating ataylab yo'q: landingda FAQ bo'limi
     * va haqiqiy sharhlar yo'q (Google soxta strukturani jazolaydi).
     *
     * @return array<string, mixed>
     */
    private static function landingJsonLd(string $locale, string $url): array
    {
        $site = self::siteUrl();
        $org = $site.'/#organization';
        $languages = self::landingAlternates() === [] ? [self::DEFAULT_LOCALE] : self::LOCALES;

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $org,
                    'name' => 'AvtoPasport',
                    'url' => $site.'/',
                    'logo' => [
                        '@type' => 'ImageObject',
                        'url' => $site.'/icon-512.png',
                        'width' => 512,
                        'height' => 512,
                    ],
                ],
                [
                    '@type' => 'WebSite',
                    '@id' => $site.'/#website',
                    'name' => 'AvtoPasport',
                    'url' => $site.'/',
                    'inLanguage' => $languages,
                    'publisher' => ['@id' => $org],
                ],
                [
                    '@type' => 'WebApplication',
                    '@id' => $site.'/#app',
                    'name' => 'AvtoPasport',
                    'url' => $url,
                    'description' => self::line('app.description', $locale),
                    'applicationCategory' => 'UtilitiesApplication',
                    'operatingSystem' => 'Web',
                    'inLanguage' => $locale,
                    'browserRequirements' => 'Requires JavaScript',
                    'offers' => [
                        '@type' => 'Offer',
                        'price' => '0',
                        'priceCurrency' => 'UZS',
                    ],
                    'publisher' => ['@id' => $org],
                ],
            ],
        ];
    }

    private static function normalize(string $locale): string
    {
        $locale = strtolower(substr(str_replace('_', '-', $locale), 0, 2));

        return in_array($locale, self::LOCALES, true) ? $locale : self::DEFAULT_LOCALE;
    }

    /**
     * @return array<string, string>
     */
    private static function lines(string $locale): array
    {
        if (! isset(self::$lines[$locale])) {
            $path = lang_path('seo/'.$locale.'.json');
            $decoded = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            self::$lines[$locale] = is_array($decoded) ? array_filter($decoded, 'is_string') : [];
        }

        return self::$lines[$locale];
    }
}
