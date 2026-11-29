<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Interfeys tili (uz — standart, ru). Ustuvorlik:
 *  1) URL prefiksi `/ru` (faqat landing), 2) `?lang=uz|ru` (cookie'ga yoziladi), 3) kirgan foydalanuvchining `users.locale`,
 *  4) cookie `locale` (1 yil), 5) `Accept-Language` (ru bo'lsa ru), 6) `uz`.
 * Landing (`/`) SEO uchun doim o'zbekcha; foydalanuvchi o'zi ruschani tanlagan bo'lsa (cookie / profil) — `/ru` ga yo'naltiriladi.
 */
final class SetLocale
{
    public const COOKIE = 'locale';

    /** 1 yil, daqiqada. */
    public const COOKIE_MINUTES = 525_600;

    /** Sorov uchun aniqlangan til manbai (test va landing yo'naltirishi uchun). */
    public const ATTRIBUTE = 'locale_source';

    public function handle(Request $request, Closure $next): Response
    {
        [$locale, $source] = self::resolve($request);
        self::apply($locale);
        $request->attributes->set(self::ATTRIBUTE, $source);

        if ($source === 'query') {
            self::queueCookie($locale);
        }

        if ($request->isMethod('GET') && $request->is('/')) {
            // Ruscha tanlangan: `/` → `/ru` (bot'larda cookie yo'q — ular doim o'zbekcha landing'ni ko'radi).
            if ($locale === 'ru' && in_array($source, ['query', 'user', 'cookie'], true)) {
                return redirect('/ru');
            }
        }

        if ($request->isMethod('GET') && $request->is('ru') && $request->query('lang') === 'uz') {
            self::queueCookie('uz');

            // `?lang=uz` saqlanadi: profilda `ru` bo'lsa ham `/` qayta `/ru` ga qaytarmasin.
            return redirect('/?lang=uz');
        }

        return $next($request);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function resolve(Request $request): array
    {
        if ($request->is('ru') || $request->is('ru/*')) {
            return ['ru', 'prefix'];
        }

        $query = $request->query('lang');
        if (is_string($query) && self::isSupported($query)) {
            return [$query, 'query'];
        }

        if ($request->is('/')) {
            $explicit = self::explicitPreference($request);

            return $explicit ?? ['uz', 'prefix'];
        }

        $explicit = self::explicitPreference($request);
        if ($explicit !== null) {
            return $explicit;
        }

        $preferred = $request->getPreferredLanguage(self::supported());
        if ($request->headers->has('Accept-Language') && is_string($preferred) && self::isSupported($preferred)) {
            return [$preferred, 'header'];
        }

        return [self::default(), 'default'];
    }

    public static function apply(string $locale): void
    {
        $locale = self::isSupported($locale) ? $locale : self::default();

        app()->setLocale($locale);
        Carbon::setLocale($locale === 'uz' ? 'uz_Latn' : $locale);
    }

    /**
     * Xato sahifalari kabi middleware'dan oldin javob beradigan joylar uchun.
     */
    public static function applyFromRequest(Request $request): void
    {
        try {
            self::apply(self::resolve($request)[0]);
        } catch (Throwable) {
            self::apply(self::default());
        }
    }

    public static function queueCookie(string $locale): void
    {
        Cookie::queue(Cookie::make(self::COOKIE, $locale, self::COOKIE_MINUTES, httpOnly: true, sameSite: 'lax'));
    }

    /**
     * @return list<string>
     */
    public static function supported(): array
    {
        /** @var list<string> $locales */
        $locales = (array) config('app.locales', ['uz', 'ru']);

        return array_values(array_filter($locales, 'is_string'));
    }

    public static function isSupported(mixed $locale): bool
    {
        return is_string($locale) && in_array($locale, self::supported(), true);
    }

    public static function default(): string
    {
        $default = (string) config('app.locale', 'uz');

        return self::isSupported($default) ? $default : 'uz';
    }

    /**
     * Foydalanuvchining o'zi tanlagan til: profil (`users.locale`), keyin cookie.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function explicitPreference(Request $request): ?array
    {
        try {
            $user = $request->user();
        } catch (Throwable) {
            $user = null;
        }

        if ($user instanceof User && self::isSupported($user->locale)) {
            return [(string) $user->locale, 'user'];
        }

        $cookie = $request->cookie(self::COOKIE);
        if (is_string($cookie) && self::isSupported($cookie)) {
            return [$cookie, 'cookie'];
        }

        return null;
    }
}
