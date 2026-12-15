<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\GarageController;
use App\Http\Controllers\GrantController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\OwnershipDocumentController;
use App\Http\Controllers\PublicShareController;
use App\Http\Controllers\ReportRequestController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\VehicleController;
use App\Http\Controllers\VehiclePhotoController;
use App\Http\Controllers\VisitController;
use App\Http\Controllers\WorkshopContactController;
use Illuminate\Support\Facades\Route;

// ARCHITECTURE §9 — Inertia route'lari.

Route::get('/', [HomeController::class, 'index'])->name('home');
// Ruscha landing (SetLocale `/ru` prefiksini ko'radi). Kabinet sahifalari prefikssiz — til cookie/profil bo'yicha.
Route::get('/ru', [HomeController::class, 'index'])->name('home.ru');

// Til almashtirgich (UZ | RU): cookie + kirgan bo'lsa users.locale.
Route::post('/locale', [LocaleController::class, 'update'])->middleware('throttle:30,1')->name('locale.update');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->prefix('garage')->group(function (): void {
    Route::get('/', [GarageController::class, 'index'])->name('garage');
    // FR-11: bitta (`id`) yoki hamma bildirishnomani o'qilgan qilish.
    Route::post('/notifications/read', [GarageController::class, 'readNotifications'])->name('notifications.read');

    Route::get('/vehicles/create', [VehicleController::class, 'create'])->name('vehicles.create');
    // VIN'larni ommaviy tekshirishga qarshi.
    Route::post('/vehicles', [VehicleController::class, 'store'])->middleware('throttle:10,1')->name('vehicles.store');
    Route::post('/vehicles/{vehicle}/claim', [VehicleController::class, 'claim'])->middleware('throttle:10,1')->name('vehicles.claim');
    Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show');
    Route::post('/vehicles/{vehicle}/plate', [VehicleController::class, 'plate'])->name('vehicles.plate');
    // Texpasport surati (FR-3.3): maydon nomi `document`.
    Route::post('/vehicles/{vehicle}/ownership-document', [VehicleController::class, 'ownershipDocument'])
        ->middleware('throttle:10,1')
        ->name('vehicles.ownership-document');
    // Mashina rasmi (egasi): maydon nomi `photo` (jpg/png/webp, ≤ 10 MB → WebP).
    Route::post('/vehicles/{vehicle}/photo', [VehicleController::class, 'photo'])
        ->middleware('throttle:10,1')
        ->name('vehicles.photo.store');
    Route::delete('/vehicles/{vehicle}/photo', [VehicleController::class, 'removePhoto'])
        ->middleware('throttle:10,1')
        ->name('vehicles.photo.destroy');

    Route::post('/visits/{visit}/acknowledge', [VisitController::class, 'acknowledge'])->name('visits.acknowledge');
    Route::post('/visits/{visit}/dispute', [VisitController::class, 'dispute'])->name('visits.dispute');

    Route::post('/vehicles/{vehicle}/grant-code', [GrantController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('grants.store');

    Route::get('/vehicles/{vehicle}/shares', [ShareController::class, 'index'])->name('shares.index');
    Route::post('/vehicles/{vehicle}/shares', [ShareController::class, 'store'])->name('shares.store');
    Route::delete('/shares/{share}', [ShareController::class, 'destroy'])->name('shares.destroy');

    Route::post('/vehicles/{vehicle}/transfer', [TransferController::class, 'store'])->name('transfers.store');
    Route::post('/transfers/{transfer}/accept', [TransferController::class, 'accept'])->name('transfers.accept');
    Route::post('/transfers/{transfer}/decline', [TransferController::class, 'decline'])->name('transfers.decline');
    Route::post('/transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');
});

// Xaridor sahifasi va QR landing — mehmonlar uchun ochiq.
Route::get('/s/{token}', [PublicShareController::class, 'show'])
    ->middleware('throttle:share-public')
    ->where('token', '[A-Za-z0-9_-]{20,100}')
    ->name('share.public');

Route::get('/v/{vehicle}', [PublicShareController::class, 'qr'])->name('vehicle.qr');

// Dalil fayli: ruxsat EvidenceController ichida (policy yoki imzolangan havola — xaridor sahifasi uchun).
Route::get('/evidence/{evidence}', [EvidenceController::class, 'show'])->name('evidence.show');

// Mashina rasmi: faqat imzolangan vaqtinchalik URL (VehiclePhoto::urls) — garaj, panellar va xaridor havolasi uchun.
Route::get('/vehicle-photos/{vehicle}/{variant}', [VehiclePhotoController::class, 'show'])
    ->middleware('throttle:300,1')
    ->where('variant', 'full|thumb')
    ->name('vehicles.photo.show');

// Texpasport hujjati: faqat moderator (OwnershipPolicy::viewDocument), admin paneldan ochiladi.
Route::get('/admin-files/ownership/{ownership}', [OwnershipDocumentController::class, 'show'])
    ->middleware(['auth', 'throttle:60,1'])
    ->whereNumber('ownership')
    ->name('ownership.document.show');

// Topilmagan manzil ham `web` guruhidan o'tsin: xato sahifasi sessiyani (kirgan/kirmagan) biladi.
// Pullik hisobot: ulashilgan havola to'lovi (shaxs / bank), bank VIN so'rovi va to'lov sahifasi (mehmonlar uchun).
Route::post('/s/{token}/unlock', [ReportRequestController::class, 'unlock'])
    ->where('token', '[A-Za-z0-9_-]{20,100}')->middleware('throttle:10,1')->name('share.unlock');
Route::get('/hisobot', [ReportRequestController::class, 'create'])->name('report.create');
Route::post('/hisobot', [ReportRequestController::class, 'store'])->middleware('throttle:10,1')->name('report.store');
Route::get('/pay/{reportRequest}', [ReportRequestController::class, 'pay'])->name('pay.show');
Route::post('/pay/{reportRequest}/paid', [ReportRequestController::class, 'markPaid'])->middleware('throttle:10,1')->name('pay.paid');

// «Burilish» (T027): tarixdan ustaxonaga qo'ng'iroq / xarita bosilishi — ustaxona panelidagi hisoblagich uchun.
Route::post('/c/{workshop:slug}', [WorkshopContactController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('workshop.contact');

Route::fallback(static fn () => abort(404));
