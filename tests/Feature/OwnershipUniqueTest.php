<?php

declare(strict_types=1);

use App\Actions\Ownership\VerifyOwnership;
use App\Actions\Vehicles\ClaimVehicle;
use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use Illuminate\Database\UniqueConstraintViolationException;

beforeEach(function (): void {
    $this->vehicle = Vehicle::factory()->claimed()->create();
});

function ownershipFor(Vehicle $vehicle, OwnershipStatus $status, ?User $user = null): Ownership
{
    $factory = Ownership::factory();
    $factory = match ($status) {
        OwnershipStatus::PendingVerification => $factory->pending(),
        OwnershipStatus::Ended => $factory->ended(),
        OwnershipStatus::Rejected => $factory->rejected(),
        OwnershipStatus::Active => $factory,
    };

    return $factory->create([
        'vehicle_id' => $vehicle->getKey(),
        'user_id' => ($user ?? User::factory()->create())->getKey(),
    ]);
}

it('bitta mashinada ikkita joriy egalik bo\'lmaydi', function (OwnershipStatus $first, OwnershipStatus $second): void {
    ownershipFor($this->vehicle, $first);

    expect(inSavepoint(fn () => ownershipFor($this->vehicle, $second)))->toThrow(UniqueConstraintViolationException::class);
    expect(Ownership::query()->where('vehicle_id', $this->vehicle->getKey())->count())->toBe(1);
})->with([
    'active + active' => [OwnershipStatus::Active, OwnershipStatus::Active],
    'active + pending' => [OwnershipStatus::Active, OwnershipStatus::PendingVerification],
    'pending + active' => [OwnershipStatus::PendingVerification, OwnershipStatus::Active],
    'pending + pending' => [OwnershipStatus::PendingVerification, OwnershipStatus::PendingVerification],
]);

it('tugagan va rad etilgan egaliklar yangi joriy egalikka xalaqit bermaydi', function (): void {
    $first = User::factory()->create();
    ownershipFor($this->vehicle, OwnershipStatus::Ended, $first);
    ownershipFor($this->vehicle, OwnershipStatus::Ended);
    ownershipFor($this->vehicle, OwnershipStatus::Rejected);
    $current = ownershipFor($this->vehicle, OwnershipStatus::Active);

    expect($this->vehicle->currentOwner()?->getKey())->toBe($current->user_id)
        ->and($this->vehicle->ownersCount())->toBe(3);
});

it('har xil mashinalarda bir vaqtda joriy egalik bo\'lishi mumkin', function (): void {
    $owner = User::factory()->create();
    ownershipFor($this->vehicle, OwnershipStatus::Active, $owner);
    ownershipFor(Vehicle::factory()->claimed()->create(), OwnershipStatus::Active, $owner);

    expect(Ownership::query()->where('user_id', $owner->getKey())->count())->toBe(2);
});

it('ClaimVehicle faqat unclaimed mashina uchun', function (): void {
    ownershipFor($this->vehicle, OwnershipStatus::Active);

    expect(fn () => app(ClaimVehicle::class)->handle(User::factory()->create(), $this->vehicle))
        ->toThrow(DomainException::class);
});

it('ClaimVehicle unclaimed mashinaga pending egalik yaratadi, ikkinchi da\'vo rad etiladi', function (): void {
    $vehicle = Vehicle::factory()->create();
    $owner = User::factory()->create();

    $ownership = app(ClaimVehicle::class)->handle($owner, $vehicle);

    expect($ownership->status)->toBe(OwnershipStatus::PendingVerification)
        ->and($vehicle->fresh()->status)->toBe(VehicleStatus::Claimed)
        ->and(fn () => app(ClaimVehicle::class)->handle(User::factory()->create(), $vehicle->fresh()))
        ->toThrow(DomainException::class);
});

it('rad etilgan da\'vodan keyin boshqa foydalanuvchi da\'vo qila oladi', function (): void {
    $vehicle = Vehicle::factory()->create();
    $ownership = app(ClaimVehicle::class)->handle(User::factory()->create(), $vehicle);

    app(VerifyOwnership::class)->handle(User::factory()->moderator()->create(), $ownership, false, 'Hujjat mos emas');

    expect($ownership->fresh()->status)->toBe(OwnershipStatus::Rejected)
        ->and($ownership->fresh()->ended_at)->not->toBeNull();

    $second = app(ClaimVehicle::class)->handle(User::factory()->create(), $vehicle->fresh());

    expect($second->status)->toBe(OwnershipStatus::PendingVerification);
});

it('bitta mashinada ikkita joriy davlat raqami bo\'lmaydi', function (): void {
    VehiclePlate::factory()->create(['vehicle_id' => $this->vehicle->getKey(), 'valid_to' => null]);
    VehiclePlate::factory()->past()->create(['vehicle_id' => $this->vehicle->getKey()]);

    expect(inSavepoint(fn () => VehiclePlate::factory()->create(['vehicle_id' => $this->vehicle->getKey(), 'valid_to' => null])))
        ->toThrow(UniqueConstraintViolationException::class);
});
