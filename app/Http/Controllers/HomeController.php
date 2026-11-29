<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function index(): Response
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
        ]);
    }

    private static function demoReportUrl(): ?string
    {
        $url = config('app.demo_report_url');

        return is_string($url) && filter_var($url, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }
}
