<?php

declare(strict_types=1);

use App\Actions\Access\IssueGrantCode;
use App\Actions\Access\RedeemGrantCode;
use App\Enums\VehicleStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Filament\Workshop\Support\VehicleHistory;
use App\Models\Vehicle;
use Illuminate\Support\Facades\Gate;

/*
 * Grant tenant chegarasi: ikki ustaxonada ishlaydigan usta A ustaxonaga berilgan grant bilan
 * B ustaxona panelida tarixni ko'rmasligi kerak (VehiclePolicy::viewHistoryIn).
 */

beforeEach(function (): void {
    ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();

    $home = makeWorkshop();
    $this->visit = makeVisit([
        'vehicle_id' => $this->vehicle->getKey(),
        'workshop_id' => $home['workshop']->getKey(),
        'odometer_km' => 87_654,
    ], VisitStatus::Confirmed);

    ['workshop' => $this->a, 'mechanic' => $this->mechanic] = makeWorkshop();
    ['workshop' => $this->b] = makeWorkshop();
    memberOf($this->b, WorkshopRole::Mechanic, $this->mechanic);

    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    app(RedeemGrantCode::class)->handle($this->mechanic, $this->a, $this->vehicle, $code);
});

it('grant faqat berilgan ustaxona nomidan amal qiladi', function (): void {
    $gate = Gate::forUser($this->mechanic);

    expect($gate->allows('viewHistory', $this->vehicle))->toBeTrue()
        ->and($gate->allows('viewHistoryIn', [$this->vehicle, $this->a]))->toBeTrue()
        ->and($gate->allows('viewHistoryIn', [$this->vehicle, $this->b]))->toBeFalse();
});

it('ustaxona a\'zosi bo\'lmagan yoki faolsiz a\'zo shu ustaxona nomidan ko\'ra olmaydi', function (): void {
    ['mechanic' => $outsider] = makeWorkshop();

    expect(Gate::forUser($outsider)->allows('viewHistoryIn', [$this->vehicle, $this->a]))->toBeFalse();

    $this->a->members()->where('user_id', $this->mechanic->getKey())->update(['active' => false]);

    expect(Gate::forUser($this->mechanic)->allows('viewHistoryIn', [$this->vehicle, $this->a]))->toBeFalse();
});

it('to\'xtatilgan ustaxonada grant amal qilmaydi', function (): void {
    $this->a->update(['status' => WorkshopStatus::Suspended]);

    expect(Gate::forUser($this->mechanic)->allows('viewHistoryIn', [$this->vehicle, $this->a]))->toBeFalse();
});

it('egasiz mashina: faqat verified ustaxona nomidan (boshqa verified a\'zolik hisoblanmaydi)', function (): void {
    $unclaimed = Vehicle::factory()->create(['status' => VehicleStatus::Unclaimed]);
    ['workshop' => $pending] = makeWorkshop(WorkshopStatus::Pending);
    memberOf($pending, WorkshopRole::Mechanic, $this->mechanic);

    $gate = Gate::forUser($this->mechanic);

    expect($gate->allows('viewHistory', $unclaimed))->toBeTrue()
        ->and($gate->allows('viewHistoryIn', [$unclaimed, $this->a]))->toBeTrue()
        ->and($gate->allows('viewHistoryIn', [$unclaimed, $pending]))->toBeFalse();
});

it('egasi va moderator har qanday ustaxona kontekstida ko\'radi', function (): void {
    memberOf($this->b, WorkshopRole::Mechanic, $this->owner);

    expect(Gate::forUser($this->owner)->allows('viewHistoryIn', [$this->vehicle, $this->b]))->toBeTrue();
});

it('panel yordamchisi tenant bo\'yicha tekshiradi; tenant yo\'q bo\'lsa — yopiq', function (): void {
    $this->actingAs($this->mechanic);

    expect(VehicleHistory::allowed($this->vehicle, $this->a))->toBeTrue()
        ->and(VehicleHistory::allowed($this->vehicle, $this->b))->toBeFalse()
        ->and(VehicleHistory::allowed($this->vehicle))->toBeFalse()
        ->and(VehicleHistory::lastConfirmedKm($this->vehicle))->toBe(87_654)
        ->and(VehicleHistory::lastConfirmedKm($this->vehicle, $this->b))->toBeNull();
});

it('Workshop paneli: A da tarix ochiq, B da "Tarix yopiq" (FindVehicle sahifasi)', function (): void {
    $this->actingAs($this->mechanic);

    $this->get("/workshop/{$this->a->slug}/find-vehicle?q={$this->vehicle->vin}")
        ->assertOk()
        ->assertSee('Xizmat tarixi')
        ->assertSee('87 654');

    $this->get("/workshop/{$this->b->slug}/find-vehicle?q={$this->vehicle->vin}")
        ->assertOk()
        ->assertDontSee('Xizmat tarixi')
        ->assertDontSee('87 654');
});
