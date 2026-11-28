<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use App\Models\User;

beforeEach(function (): void {
    $this->withoutVite();
});

it('asosiy sahifalar mehmon uchun ochiladi', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    ['token' => $token] = app(CreateShareLink::class)->handle($owner, $vehicle, 7, null);

    $this->get('/')->assertOk();
    $this->get('/login')->assertOk();
    $this->get('/register')->assertOk();
    $this->get('/garage')->assertRedirect('/login');
    $this->get('/s/'.$token)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get('/v/'.$vehicle->public_id)->assertOk();
    $this->get('/admin/login')->assertOk();
    $this->get('/workshop/login')->assertOk();
});

it('kirgan foydalanuvchi garajini ko\'radi, ustaxonasi yo\'q bo\'lsa /workshop ro\'yxatdan o\'tishga olib boradi', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/garage')->assertOk();
    $this->actingAs($user)->get('/admin')->assertForbidden();

    $response = $this->actingAs($user)->get('/workshop');
    expect($response->getStatusCode())->toBeIn([200, 302]);
    if ($response->getStatusCode() === 302) {
        expect($response->headers->get('Location'))->toContain('/workshop/new');
    }

    $this->actingAs($user)->get('/workshop/new')->assertOk();
});

it('xavfsizlik header\'lari qo\'yiladi', function (): void {
    $this->get('/login')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy-Report-Only');
});
