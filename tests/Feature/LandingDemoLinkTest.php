<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia;

// Landingdagi "namuna hisobot" tugmasi faqat havola ishlab turganda ko'rinadi — siniq (404/410) havola ko'rsatilmaydi.

beforeEach(function (): void {
    $this->withoutVite();
    Cache::flush();
});

it('ishlayotgan demo havola landingda ko\'rsatiladi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['token' => $token] = app(CreateShareLink::class)->handle($owner, $vehicle, 30, 'Demo');
    config(['app.demo_report_url' => "https://autopassport.uz/s/{$token}"]);

    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('demoReportUrl', "https://autopassport.uz/s/{$token}"));
});

it('bekor qilingan yoki mavjud bo\'lmagan demo havola yashiriladi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['token' => $token, 'link' => $link] = app(CreateShareLink::class)->handle($owner, $vehicle, 30, 'Demo');
    $link->forceFill(['revoked_at' => now()])->save();

    config(['app.demo_report_url' => "https://autopassport.uz/s/{$token}"]);
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('demoReportUrl', null));

    config(['app.demo_report_url' => 'https://autopassport.uz/s/mavjud-emas-token']);
    $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('demoReportUrl', null));
});
