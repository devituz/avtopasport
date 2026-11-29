<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Support\ErrorPage;
use App\Support\RetryAfter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // SEO (robots.txt, sitemap.xml, OG rasm) — web guruhisiz, sessiya/cookie'siz.
        then: static function (): void {
            Route::group([], __DIR__.'/../routes/seo.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // NPM / Traefik ortida: X-Forwarded-* (HTTPS aniqlash, real IP — rate limit uchun).
        // X-Forwarded-Host'ga ishonilmaydi: absolute URL'lar (share, imzolangan dalil) APP_URL'dan.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT,
        );

        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            SetLocale::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->redirectGuestsTo(static fn (): string => route('login'));
        $middleware->redirectUsersTo(static fn (): string => route('garage'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isInertiaWeb = static fn (Request $request): bool => ! $request->hasHeader('X-Livewire')
            && ($request->hasHeader('X-Inertia') || ! $request->expectsJson());

        // Biznes qoidasi xatosi: Inertia'da flash.error, API'da 422.
        // Filament (Livewire) so'rovlari bu yerda ushlanmaydi — Filament amallari o'zi notification ko'rsatadi.
        $exceptions->render(static function (DomainException $e, Request $request) use ($isInertiaWeb) {
            if ($request->hasHeader('X-Livewire')) {
                return null;
            }

            if (! $isInertiaWeb($request)) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        });

        // URL'dagi yozuv kaliti raqam bo'lmasa (masalan /admin/audit-logs/create, /admin/ownerships/abc),
        // Postgres bigint ustuniga solishtirish 22P02 xatosini beradi — bu "topilmadi", 500 emas.
        $exceptions->render(static function (QueryException $e, Request $request) {
            if ($request->isMethod('GET') && ! $request->hasHeader('X-Livewire') && in_array((string) $e->getCode(), ['22P02', '22003'], true)) {
                abort(404);
            }

            return null;
        });

        // Ruxsat yo'q: Inertia amallarida (POST/DELETE) sahifa o'rniga toast.
        $exceptions->render(static function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }

            return back()->with('error', __("Sizda bu amal uchun ruxsat yo'q."));
        });

        $exceptions->render(static function (ThrottleRequestsException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }

            $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return back()->with('error', RetryAfter::message($retry));
        });

        $exceptions->render(static function (TokenMismatchException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia')) {
                return null;
            }

            // CSRF xatosi SetLocale'dan oldin chiqadi.
            SetLocale::applyFromRequest($request);

            return back()->with('error', __("Sahifa eskirdi. Qaytadan urinib ko'ring."));
        });

        // Bekor qilingan yoki muddati o'tgan xaridor havolasi (ResolveShareLink → 410).
        $exceptions->render(static function (HttpExceptionInterface $e, Request $request) {
            if ($e->getStatusCode() !== 410 || ! $request->is('s/*')) {
                return null;
            }

            $response = Inertia::render('Public/ShareGone')->toResponse($request)->setStatusCode(410);
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        });

        // 403/404/419/429/500/503 — o'zbekcha Inertia xato sahifasi (Filament/Livewire'dan tashqari).
        $exceptions->respond(static function (SymfonyResponse $response, Throwable $e, Request $request): SymfonyResponse {
            return ErrorPage::shouldRender($response, $request) ? ErrorPage::render($response, $request) : $response;
        });
    })->create();
