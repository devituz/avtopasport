<?php

declare(strict_types=1);

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Xato sahifalari (403, 404, 419, 429, 500, 503): Inertia/web so'rovlari uchun `Pages/Error.tsx`.
 * Filament panellari (/admin, /workshop) va Livewire so'rovlariga tegilmaydi — ularda
 * `resources/views/errors/*.blade.php` ko'rinadi. APP_DEBUG=true da 500 uchun Laravel debug sahifasi qoladi.
 */
final class ErrorPage
{
    /** @var list<int> */
    public const STATUSES = [403, 404, 419, 429, 500, 503];

    public static function shouldRender(Response $response, Request $request): bool
    {
        $status = $response->getStatusCode();

        if (! in_array($status, self::STATUSES, true)) {
            return false;
        }

        if ($status === 500 && (bool) config('app.debug')) {
            return false;
        }

        if ($request->hasHeader('X-Livewire') || $request->is('admin', 'admin/*', 'workshop', 'workshop/*', 'livewire/*', 'livewire-*')) {
            return false;
        }

        if ($request->hasHeader('X-Inertia')) {
            return true;
        }

        return $request->isMethodSafe() && ! $request->expectsJson();
    }

    public static function render(Response $response, Request $request): Response
    {
        $status = $response->getStatusCode();
        $retryAfter = $response->headers->get('Retry-After');

        // Xato HandleInertiaRequests'dan OLDIN chiqqan bo'lsa (masalan route-model binding 404), umumiy proplar
        // (auth, flash) hali ulashilmagan — sarlavha "Kirish" ko'rsatib qo'ymasin.
        if (Inertia::getShared('auth') === null) {
            // Middleware'dan oldin chiqqan xato — til ham hali aniqlanmagan.
            SetLocale::applyFromRequest($request);
        }

        if ($request->hasSession() && Inertia::getShared('auth') === null) {
            Inertia::share(app(HandleInertiaRequests::class)->share($request));
        }

        $page = Inertia::render('Error', [
            'status' => $status,
            'authenticated' => self::authenticated($request),
            'retryAfter' => is_numeric($retryAfter) ? RetryAfter::human((int) $retryAfter) : null,
        ])->toResponse($request)->setStatusCode($status);

        if ($retryAfter !== null) {
            $page->headers->set('Retry-After', $retryAfter);
        }

        $page->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $page->headers->set('Cache-Control', 'private, no-store');

        return $page;
    }

    /**
     * Sessiya ishga tushmagan bo'lishi mumkin (masalan 503 global middleware'da) — xato sahifasi shunda ham chiqsin.
     */
    private static function authenticated(Request $request): bool
    {
        try {
            return $request->hasSession() && $request->user() !== null;
        } catch (Throwable) {
            return false;
        }
    }
}
