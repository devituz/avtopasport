<?php

declare(strict_types=1);

use App\Models\ServiceVisit;
use Inertia\Testing\AssertableInertia;

// "Oxirgi probeg" — eng so'nggi tashrifdagi ko'rsatkich, maksimum emas: probeg orqaga ketgan bo'lsa
// egasi garajda ham, mashina sahifasida ham xaridor hisobotidagi bilan bir xil raqamni ko'radi.

beforeEach(function (): void {
    $this->withoutVite();
    ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();

    ServiceVisit::factory()->confirmed()->create([
        'vehicle_id' => $this->vehicle->id,
        'visit_date' => now()->subMonths(6)->toDateString(),
        'odometer_km' => 90_000,
    ]);
    ServiceVisit::factory()->confirmed()->create([
        'vehicle_id' => $this->vehicle->id,
        'visit_date' => now()->subMonth()->toDateString(),
        'odometer_km' => 70_000,
    ]);
});

it('garaj ro\'yxatida oxirgi tashrif probegi ko\'rinadi', function (): void {
    $this->actingAs($this->owner)->get(route('garage'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('vehicles.0.last_km', 70_000));
});

it('mashina sahifasida oxirgi tashrif probegi ko\'rinadi', function (): void {
    $this->actingAs($this->owner)->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('stats.last_km', 70_000));
});
