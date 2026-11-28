<?php

declare(strict_types=1);

use App\Exceptions\DomainException;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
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

        // Ruxsat yo'q: Inertia amallarida (POST/DELETE) sahifa o'rniga toast.
        $exceptions->render(static function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }

            return back()->with('error', "Sizda bu amal uchun ruxsat yo'q.");
        });

        $exceptions->render(static function (ThrottleRequestsException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia') || $request->isMethod('GET')) {
                return null;
            }

            $retry = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            return back()->with('error', sprintf("Juda ko'p urinish. %d soniyadan keyin qayta urinib ko'ring.", max(1, $retry)));
        });

        $exceptions->render(static function (TokenMismatchException $e, Request $request) {
            if (! $request->hasHeader('X-Inertia')) {
                return null;
            }

            return back()->with('error', "Sahifa eskirdi. Qaytadan urinib ko'ring.");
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
    })->create();
