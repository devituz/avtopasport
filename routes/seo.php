<?php

declare(strict_types=1);

use App\Http\Controllers\SeoController;
use Illuminate\Support\Facades\Route;

// SEO: robots.txt, sitemap.xml va xaridor havolasining OG rasmi.
// `web` guruhisiz (sessiya/cookie yo'q) — javoblar ommaviy keshlanadi. bootstrap/app.php → withRouting(then:).

Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');

// /s/* emas: SecurityHeaders u yerga `no-store` qo'yadi va 410 xato sahifasini HTML qilib beradi — rasm uchun mos emas.
Route::get('/og/s/{token}.jpg', [SeoController::class, 'shareImage'])
    ->middleware('throttle:share-public')
    ->where('token', '[A-Za-z0-9_-]{20,100}')
    ->name('share.og');
