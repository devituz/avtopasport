<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ShareLink;
use App\Support\Pricing;
use App\Support\Seo;
use App\Support\SupportContact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Home', [
            'links' => [
                'garage' => Route::has('garage') ? route('garage', absolute: false) : '/garage',
                'login' => Route::has('login') ? route('login', absolute: false) : '/login',
                'register' => Route::has('register') ? route('register', absolute: false) : '/register',
                'workshop' => '/workshop',
            ],
            // Ro'yxatdan o'tmasdan ko'rish mumkin bo'lgan demo xaridor hisoboti (env DEMO_REPORT_URL). null — tugma ko'rsatilmaydi.
            'demoReportUrl' => self::demoReportUrl(),
            'appUrl' => rtrim((string) config('app.url'), '/'),
            // Narxlar (super admin «Narxlar» sahifasi); 0 — bepul (pilot).
            'prices' => Pricing::all(),
            'supportContact' => SupportContact::value(),
        ])->withViewData([
            // Server tomonidagi meta (crawler JS'ni bajarmaydi): `/` — uz, `/ru` — ru; hreflang, OG, JSON-LD.
            'meta' => Seo::landing($request->routeIs('home.ru') ? 'ru' : Seo::DEFAULT_LOCALE),
        ]);
    }

    private static function demoReportUrl(): ?string
    {
        $url = config('app.demo_report_url');

        if (! is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false || preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        // Demo havola bekor qilingan, muddati tugagan yoki baza qayta to'ldirilgan bo'lsa — landing siniq (404/410)
        // havola ko'rsatmasin, tugma yashirinadi. Tekshiruv 5 daqiqa keshlanadi (landing tez qolsin).
        $path = (string) parse_url($url, PHP_URL_PATH);

        if (preg_match('#^/s/([A-Za-z0-9_-]+)$#', $path, $m) !== 1) {
            return $url;
        }

        $alive = Cache::remember('landing:demo-report:'.sha1($m[1]), now()->addMinutes(5), static fn (): bool => ShareLink::query()
            ->active()
            ->where('token_hash', ShareLink::hashToken($m[1]))
            ->exists());

        return $alive ? $url : null;
    }
}
