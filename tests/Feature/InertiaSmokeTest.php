<?php

declare(strict_types=1);

use App\Actions\Vehicles\RegisterVehicle;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\OwnershipTransfer;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

it('runs the garage flow', function () {
    $this->get('/register')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Auth/Register', false));

    $this->post('/register', ['name' => 'Aziz Karimov', 'phone' => '90 123 45 67', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
        ->assertRedirect('/garage');
    $user = User::query()->where('phone', '+998901234567')->firstOrFail();
    $this->assertAuthenticatedAs($user);

    $this->get('/garage')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Garage/Index', false)
        ->where('auth.user.phone', '+998901234567')->has('vehicles', 0)->where('pendingTransfers', 0));

    // invalid
    $this->post('/garage/vehicles', ['vin' => 'abc'])->assertSessionHasErrors(['vin', 'brand', 'model', 'year', 'color']);

    $this->post('/garage/vehicles', ['vin' => '1m8gdm9axkp042788', 'brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2019, 'color' => 'Oq', 'plate' => '01 a 123 bc'])
        ->assertRedirect();
    $vehicle = Vehicle::query()->where('vin', '1M8GDM9AXKP042788')->firstOrFail();

    $this->get("/garage/vehicles/{$vehicle->public_id}")->assertOk()->assertInertia(fn (Assert $p) => $p->component('Garage/VehicleShow', false)
        ->where('vehicle.plate', '01A123BC')->where('can.manage', true)->missing('visits'));

    // deferred props
    $this->get("/garage/vehicles/{$vehicle->public_id}", [
        'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Garage/VehicleShow', 'X-Inertia-Partial-Data' => 'visits,odometer',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
    ])->assertOk()->assertJsonPath('props.visits', [])->assertJsonPath('props.odometer', []);

    // grant code
    $this->from("/garage/vehicles/{$vehicle->public_id}")->post("/garage/vehicles/{$vehicle->public_id}/grant-code")
        ->assertRedirect()->assertSessionHas('grant');
    expect(session('grant.code'))->toMatch('/^\d{6}$/');

    // share
    $this->from("/garage/vehicles/{$vehicle->public_id}")->post("/garage/vehicles/{$vehicle->public_id}/shares", ['days' => 7, 'label' => 'OLX'])
        ->assertSessionHas('share');
    $url = session('share.url');
    expect($url)->toContain('/s/');
    $this->getJson("/garage/vehicles/{$vehicle->public_id}/shares")->assertOk()->assertJsonCount(1, 'data');
    $link = ShareLink::query()->firstOrFail();

    // plate change
    $this->post("/garage/vehicles/{$vehicle->public_id}/plate", ['plate' => '01B777AA'])->assertSessionHas('success');
    // bir xil raqam -> xato maydon ostida (toast emas)
    $this->from("/garage/vehicles/{$vehicle->public_id}")->post("/garage/vehicles/{$vehicle->public_id}/plate", ['plate' => '01B777AA'])
        ->assertRedirect("/garage/vehicles/{$vehicle->public_id}")->assertSessionHasErrors('plate')->assertSessionMissing('error');

    // conflict: duplicate VIN
    $this->from('/garage/vehicles/create')->post('/garage/vehicles', ['vin' => '1M8GDM9AXKP042788', 'brand' => 'X', 'model' => 'Y', 'year' => 2019, 'color' => 'Oq'])
        ->assertRedirect('/garage/vehicles/create')->assertSessionHas('vin_conflict.type', 'taken');

    // transfer to another user
    $buyer = User::factory()->create(['phone' => '+998900000031']);
    $this->post("/garage/vehicles/{$vehicle->public_id}/transfer", ['phone' => '+998 90 000 00 31'])->assertSessionHas('success');
    $transfer = OwnershipTransfer::query()->firstOrFail();

    // Inertia 403 → toast
    $this->post("/garage/transfers/{$transfer->public_id}/accept", [], ['X-Inertia' => 'true'])->assertSessionHas('error');

    // revoke share
    $this->delete("/garage/shares/{$link->public_id}")->assertSessionHas('success');

    $this->actingAs($buyer)->get('/garage')->assertInertia(fn (Assert $p) => $p->has('incomingTransfers', 1)->where('pendingTransfers', 1));
    $this->actingAs($buyer)->post("/garage/transfers/{$transfer->public_id}/accept")->assertRedirect("/garage/vehicles/{$vehicle->public_id}");
    $this->actingAs($buyer)->get('/garage')->assertInertia(fn (Assert $p) => $p->has('vehicles', 1));

    // old owner no longer manages → 403
    $this->actingAs($user)->get("/garage/vehicles/{$vehicle->public_id}")->assertForbidden();

    // unclaimed claim flow
    $mech = User::factory()->create();
    $ws = Workshop::factory()->create();
    $unclaimed = app(RegisterVehicle::class)->handle($mech, ['vin' => 'JH4KA8260MC000000', 'brand' => 'Kia', 'model' => 'K5', 'year' => 2021, 'color' => 'Qora'], $ws);
    $this->actingAs($user)->from('/garage/vehicles/create')->post('/garage/vehicles', ['vin' => $unclaimed->vin, 'brand' => 'Kia', 'model' => 'K5', 'year' => 2021, 'color' => 'Qora'])
        ->assertSessionHas('vin_conflict.type', 'unclaimed');
    $this->actingAs($user)->get('/garage/vehicles/create')->assertInertia(fn (Assert $p) => $p->where('conflict.vehicle.public_id', $unclaimed->public_id));
    $this->actingAs($user)->post("/garage/vehicles/{$unclaimed->public_id}/claim")->assertRedirect("/garage/vehicles/{$unclaimed->public_id}");

    // logout + login + throttle
    $this->actingAs($user)->post('/logout')->assertRedirect('/');
    auth()->logout();
    $this->post('/login', ['phone' => '+998901234567', 'password' => 'wrong'])->assertSessionHasErrors('phone');
    $this->post('/login', ['phone' => '901234567', 'password' => 'secret123'])->assertRedirect('/garage');

    // security headers
    $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});
