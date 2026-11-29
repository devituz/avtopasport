<?php

declare(strict_types=1);

use App\Actions\Services\ConfirmVisit;
use App\Actions\Services\CreateVisit;
use App\Actions\Services\SubmitVisit;
use App\Actions\Workshops\CreateWorkshop;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ServiceVisit;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;

it('shows visits, acknowledges, disputes and 410s', function () {
    $this->withoutVite();
    $owner = User::factory()->create(['phone' => '+998900000030']);
    $admin = User::factory()->create(['phone' => '+998900000010']);
    $ws = app(CreateWorkshop::class)->handle($admin, ['name' => 'Turbo Servis', 'stir' => '123456789', 'address' => 'Chilonzor 1', 'city' => 'Toshkent', 'phone' => '+998711234567']);

    $this->actingAs($owner)->post('/garage/vehicles', ['vin' => '1M8GDM9AXKP042788', 'brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2019, 'color' => 'Oq']);
    $vehicle = Vehicle::query()->firstOrFail();

    foreach ([[90, 10000], [60, 20000], [30, 15000]] as [$days, $km]) {
        $v = app(CreateVisit::class)->handle($admin, $ws, $vehicle, [
            'visit_date' => now()->subDays($days)->toDateString(), 'odometer_km' => $km, 'workshop_note' => 'ok',
            'items' => [['category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Moy almashtirildi', 'price' => 250000]],
        ]);
        app(SubmitVisit::class)->handle($admin, $v);
        app(ConfirmVisit::class)->handle($admin, $v->fresh());
    }

    $version = (string) app(HandleInertiaRequests::class)->version(request());
    $res = $this->actingAs($owner)->get("/garage/vehicles/{$vehicle->public_id}", [
        'X-Inertia' => 'true', 'X-Inertia-Version' => $version,
        'X-Inertia-Partial-Component' => 'Garage/VehicleShow', 'X-Inertia-Partial-Data' => 'visits,odometer',
    ])->assertOk();
    expect($res->json('props.visits'))->toHaveCount(3);
    expect($res->json('props.odometer.2.anomaly'))->toBeTrue();
    expect($res->json('props.visits.0.items.0.price'))->toBe(250000);

    $full = $this->actingAs($owner)->get("/garage/vehicles/{$vehicle->public_id}", ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->json('props');
    // Oxirgi probeg — eng so'nggi tashrifniki (orqaga ketgan 15 000), maksimum 20 000 emas.
    expect($full['stats'])->toMatchArray(['visits_count' => 3, 'last_km' => 15000, 'anomalies' => 1]);

    $visit = ServiceVisit::query()->orderBy('id')->firstOrFail();
    $this->actingAs($owner)->post("/garage/visits/{$visit->public_id}/acknowledge")->assertSessionHas('success');
    $this->actingAs($owner)->post("/garage/visits/{$visit->public_id}/acknowledge", [], ['X-Inertia' => 'true'])->assertSessionHas('error');
    $this->actingAs($owner)->post("/garage/visits/{$visit->public_id}/dispute", ['reason' => 'short'])->assertSessionHasErrors('reason');
    $this->actingAs($owner)->post("/garage/visits/{$visit->public_id}/dispute", ['reason' => 'Bu sanada mashina ustaxonada bo‘lmagan'])->assertSessionHas('success');
    expect($visit->fresh()->status->value)->toBe('disputed');

    // share + revoke -> 410 ShareGone
    $this->actingAs($owner)->post("/garage/vehicles/{$vehicle->public_id}/shares", ['days' => 1]);
    $url = session('share.url');
    $path = parse_url($url, PHP_URL_PATH);
    $this->get($path)->assertOk();
    $link = ShareLink::query()->firstOrFail();
    $this->actingAs($owner)->delete("/garage/shares/{$link->public_id}");
    $this->get($path)->assertStatus(410)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});
