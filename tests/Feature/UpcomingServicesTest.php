<?php

declare(strict_types=1);

use App\Actions\Services\VisitData;
use App\Enums\VisitStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Notifications\ServiceDue;
use App\Support\UpcomingServices;
use Illuminate\Support\Facades\Notification;

/**
 * Tasdiqlangan tashrif + bitta ish (keyingi xizmat oralig'i bilan).
 *
 * @param  array<string, mixed>  $item
 */
function confirmedVisitWithItem(Vehicle $vehicle, Workshop $workshop, string $date, int $km, array $item): ServiceVisit
{
    $visit = makeVisit(['vehicle_id' => $vehicle->id, 'workshop_id' => $workshop->id, 'visit_date' => $date, 'odometer_km' => $km], VisitStatus::Draft, withItem: false);
    ServiceItem::factory()->create(array_merge(['service_visit_id' => $visit->id], $item));
    $visit->update(['status' => VisitStatus::Submitted, 'submitted_at' => now()]);
    $visit->update(['status' => VisitStatus::Confirmed, 'confirmed_at' => now(), 'confirmed_by_user_id' => User::factory()->create()->id]);

    return $visit->refresh();
}

it('computes due date/km and status; a newer job in the same category supersedes the old one', function (): void {
    ['workshop' => $workshop] = makeWorkshop();
    ['vehicle' => $vehicle] = makeOwnedVehicle();

    confirmedVisitWithItem($vehicle, $workshop, today()->subMonths(12)->toDateString(), 50_000, [
        'category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Eski moy', 'next_service_km' => 10_000, 'next_service_months' => 6,
    ]);
    confirmedVisitWithItem($vehicle, $workshop, today()->subMonths(6)->addDays(10)->toDateString(), 58_000, [
        'category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Moy va filtr', 'next_service_km' => 10_000, 'next_service_months' => 6,
    ]);
    confirmedVisitWithItem($vehicle, $workshop, today()->subMonths(1)->toDateString(), 60_000, [
        'category' => 'brakes', 'action' => 'replaced', 'description' => 'Kolodka', 'next_service_km' => 30_000, 'next_service_months' => null,
    ]);

    $rows = UpcomingServices::forVehicle($vehicle);

    expect($rows)->toHaveCount(2)
        ->and($rows[0]['title'])->toBe('Moy va filtr')
        ->and($rows[0]['status'])->toBe('soon')
        ->and($rows[0]['due_km'])->toBe(68_000)
        ->and($rows[0]['workshop']['name'])->toBe($workshop->name)
        ->and($rows[1]['title'])->toBe('Kolodka')
        ->and($rows[1]['status'])->toBe('ok')
        ->and($rows[1]['km_left'])->toBe(30_000);
});

it('reminds the current owner once per due job', function (): void {
    Notification::fake();
    ['workshop' => $workshop] = makeWorkshop();
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();

    confirmedVisitWithItem($vehicle, $workshop, today()->subMonths(7)->toDateString(), 40_000, [
        'category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Moy', 'next_service_km' => null, 'next_service_months' => 6,
    ]);

    $this->artisan('services:remind')->assertSuccessful();
    $this->artisan('services:remind')->assertSuccessful();

    Notification::assertSentToTimes($owner, ServiceDue::class, 1);
});

it('shows upcoming services on the owner vehicle page', function (): void {
    ['workshop' => $workshop] = makeWorkshop();
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();

    confirmedVisitWithItem($vehicle, $workshop, today()->toDateString(), 10_000, [
        'category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Moy', 'next_service_km' => 10_000, 'next_service_months' => 6,
    ]);

    $this->actingAs($owner)->get(route('vehicles.show', $vehicle))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('upcoming', 1)->where('upcoming.0.due_km', 20_000));
});

it('rejects an invalid next-service interval', function (): void {
    expect(fn () => VisitData::items([[
        'category' => 'engine_oil', 'action' => 'replaced', 'description' => 'Moy', 'next_service_km' => 5,
    ]]))->toThrow(DomainException::class);
});
