<?php

declare(strict_types=1);

use App\Actions\Access\IssueGrantCode;
use App\Actions\Access\RedeemGrantCode;
use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Exceptions\DomainException;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Gate;

beforeEach(function (): void {
    ['vehicle' => $this->vehicle, 'owner' => $this->owner] = makeOwnedVehicle();
    // Mashinaga xizmat ko'rsatgan ustaxona (tashrif egasi).
    $home = makeWorkshop();
    $this->visit = makeVisit([
        'vehicle_id' => $this->vehicle->getKey(),
        'workshop_id' => $home['workshop']->getKey(),
    ], VisitStatus::Confirmed);
    // Boshqa ustaxona — grant so'raydi.
    ['workshop' => $this->workshop, 'mechanic' => $this->mechanic] = makeWorkshop();
});

function issueAndRedeem(object $test): VehicleAccessGrant
{
    $code = app(IssueGrantCode::class)->handle($test->owner, $test->vehicle);

    return app(RedeemGrantCode::class)->handle($test->mechanic, $test->workshop, $test->vehicle, $code);
}

it('grant\'siz boshqa ustaxona tarixni ko\'ra olmaydi (403)', function (): void {
    $gate = Gate::forUser($this->mechanic);

    expect($gate->allows('viewHistory', $this->vehicle))->toBeFalse()
        ->and($gate->allows('view', $this->visit))->toBeFalse()
        ->and($gate->allows('viewBasic', $this->vehicle))->toBeTrue()
        ->and(fn () => $gate->authorize('viewHistory', $this->vehicle))->toThrow(AuthorizationException::class);

    try {
        $gate->authorize('viewHistory', $this->vehicle);
        $this->fail('AuthorizationException kutilgan edi');
    } catch (AuthorizationException $e) {
        // Laravel exception handler uni HTTP 403 ga aylantiradi.
        $response = app(ExceptionHandler::class)->render(request(), $e);
        expect($response->getStatusCode())->toBe(403);
    }
});

it('kod 6 raqamli, 10 daqiqa amal qiladi va ochiq holda saqlanmaydi', function (): void {
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $grant = VehicleAccessGrant::query()->latest('id')->firstOrFail();

    expect($code)->toMatch('/^\d{6}$/')
        ->and($grant->code_hash)->not->toBe($code)
        ->and($grant->code_hash)->not->toContain($code)
        ->and($grant->code_expires_at->between(now()->addMinutes(9), now()->addMinutes(11)))->toBeTrue()
        ->and($grant->isActive())->toBeFalse();
});

it('to\'g\'ri kod 24 soatlik grant ochadi va tarix ko\'rinadi', function (): void {
    $grant = issueAndRedeem($this);

    expect($grant->isActive())->toBeTrue()
        ->and($grant->workshop_id)->toBe($this->workshop->getKey())
        ->and($grant->expires_at->between(now()->addHours(23), now()->addHours(25)))->toBeTrue()
        ->and(Gate::forUser($this->mechanic)->allows('viewHistory', $this->vehicle))->toBeTrue()
        ->and(Gate::forUser($this->mechanic)->allows('view', $this->visit))->toBeTrue();
});

it('grant ustaxonaning boshqa a\'zolariga ham amal qiladi, boshqa ustaxonaga emas', function (): void {
    issueAndRedeem($this);
    $colleague = memberOf($this->workshop);
    $outsider = makeWorkshop()['mechanic'];

    expect(Gate::forUser($colleague)->allows('viewHistory', $this->vehicle))->toBeTrue()
        ->and(Gate::forUser($outsider)->allows('viewHistory', $this->vehicle))->toBeFalse();
});

it('noto\'g\'ri kod rad etiladi', function (string $code): void {
    app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);

    expect(fn () => app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $code))
        ->toThrow(DomainException::class);
    expect(Gate::forUser($this->mechanic)->allows('viewHistory', $this->vehicle))->toBeFalse();
})->with(['000000x', '12345', 'abcdef']);

it('kodni ikki marta ishlatib bo\'lmaydi', function (): void {
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $code);
    $other = makeWorkshop();

    expect(fn () => app(RedeemGrantCode::class)->handle($other['mechanic'], $other['workshop'], $this->vehicle, $code))
        ->toThrow(DomainException::class);
});

it('kod 10 daqiqadan keyin ishlamaydi', function (): void {
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $this->travel(11)->minutes();

    expect(fn () => app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $code))
        ->toThrow(DomainException::class);
});

it('kod boshqa mashinaga ishlamaydi', function (): void {
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $otherVehicle = makeOwnedVehicle($this->owner)['vehicle'];

    expect(fn () => app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $otherVehicle, $code))
        ->toThrow(DomainException::class);
});

it('yangi kod eski ishlatilmagan kodni bekor qiladi', function (): void {
    $first = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $second = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);

    if ($first !== $second) {
        expect(fn () => app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $first))
            ->toThrow(DomainException::class);
    }

    expect(app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $second)->isActive())->toBeTrue();
});

it('grant 24 soatdan keyin tugaydi', function (): void {
    issueAndRedeem($this);
    $this->travel(25)->hours();

    expect(Gate::forUser($this->mechanic)->allows('viewHistory', $this->vehicle))->toBeFalse();
});

it('bekor qilingan grant ruxsat bermaydi', function (): void {
    $grant = issueAndRedeem($this);
    $grant->update(['revoked_at' => now()]);

    expect(Gate::forUser($this->mechanic)->allows('viewHistory', $this->vehicle))->toBeFalse();
});

it('ustaxona to\'xtatilsa grant ishlamaydi', function (WorkshopStatus $status): void {
    issueAndRedeem($this);
    $this->workshop->update(['status' => $status]);

    expect(Gate::forUser($this->mechanic)->allows('viewHistory', $this->vehicle))->toBeFalse();
})->with([WorkshopStatus::Suspended, WorkshopStatus::Blocked]);

it('a\'zo bo\'lmagan yoki to\'xtatilgan ustaxona kodni ishlata olmaydi', function (): void {
    $code = app(IssueGrantCode::class)->handle($this->owner, $this->vehicle);
    $stranger = User::factory()->create();

    expect(fn () => app(RedeemGrantCode::class)->handle($stranger, $this->workshop, $this->vehicle, $code))
        ->toThrow(DomainException::class);

    $this->workshop->update(['status' => WorkshopStatus::Suspended]);

    expect(fn () => app(RedeemGrantCode::class)->handle($this->mechanic, $this->workshop, $this->vehicle, $code))
        ->toThrow(DomainException::class);
});

it('faqat joriy ega kod bera oladi', function (): void {
    expect(fn () => app(IssueGrantCode::class)->handle(User::factory()->create(), $this->vehicle))
        ->toThrow(DomainException::class)
        ->and(fn () => app(IssueGrantCode::class)->handle($this->mechanic, $this->vehicle))
        ->toThrow(DomainException::class);
});

it('unclaimed mashina tarixini faqat verified ustaxona a\'zosi grant\'siz ko\'radi', function (WorkshopStatus $status, bool $allowed): void {
    $vehicle = Vehicle::factory()->create();
    $member = makeWorkshop($status)['mechanic'];

    expect(Gate::forUser($member)->allows('viewHistory', $vehicle))->toBe($allowed);
})->with([
    'verified' => [WorkshopStatus::Verified, true],
    'pending' => [WorkshopStatus::Pending, false],
    'suspended' => [WorkshopStatus::Suspended, false],
]);
