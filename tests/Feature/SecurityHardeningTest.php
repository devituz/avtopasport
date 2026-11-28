<?php

declare(strict_types=1);

use App\Actions\Access\IssueGrantCode;
use App\Actions\Access\RedeemGrantCode;
use App\Actions\Ownership\VerifyOwnership;
use App\Actions\Sharing\CreateShareLink;
use App\Actions\Sharing\ResolveShareLink;
use App\Actions\Workshops\LinkPendingInvites;
use App\Enums\OwnershipStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Models\Ownership;
use App\Models\User;
use App\Models\VehicleAccessGrant;
use App\Models\WorkshopMember;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function (): void {
    $this->withoutVite();
});

it('grant olgan usta egasi sahifasini (narx, nizo matni, egalar soni) ochmaydi — 403', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
    $home = makeWorkshop();
    makeVisit(['vehicle_id' => $vehicle->getKey(), 'workshop_id' => $home['workshop']->getKey()], VisitStatus::Confirmed);

    ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
    $code = app(IssueGrantCode::class)->handle($owner, $vehicle);
    app(RedeemGrantCode::class)->handle($mechanic, $workshop, $vehicle, $code);

    expect(Gate::forUser($mechanic)->allows('viewHistory', $vehicle))->toBeTrue();

    $this->actingAs($mechanic)->get(route('vehicles.show', $vehicle))->assertForbidden();
    $this->actingAs($owner)->get(route('vehicles.show', $vehicle))->assertOk();
    $this->actingAs(User::factory()->moderator()->create())->get(route('vehicles.show', $vehicle))->assertOk();
});

it('rad etilgan egalik da\'vosining share link va grant\'lari bekor qilinadi (FR-3.5)', function (): void {
    ['vehicle' => $vehicle, 'owner' => $claimer, 'ownership' => $ownership] = makeOwnedVehicle(null, OwnershipStatus::PendingVerification);
    ['token' => $token] = app(CreateShareLink::class)->handle($claimer, $vehicle, 7, null);
    ['workshop' => $workshop, 'mechanic' => $mechanic] = makeWorkshop();
    $code = app(IssueGrantCode::class)->handle($claimer, $vehicle);
    app(RedeemGrantCode::class)->handle($mechanic, $workshop, $vehicle, $code);

    app(VerifyOwnership::class)->handle(User::factory()->moderator()->create(), $ownership, false, 'Hujjat mos emas');

    expect(fn () => app(ResolveShareLink::class)->handle($token))->toThrow(HttpException::class)
        ->and(VehicleAccessGrant::query()->where('vehicle_id', $vehicle->getKey())->whereNull('revoked_at')->count())->toBe(0);
});

it('havola yaratgan odam endi joriy ega bo\'lmasa havola 410 beradi (ikkinchi qatlam)', function (): void {
    ['vehicle' => $vehicle, 'owner' => $owner, 'ownership' => $ownership] = makeOwnedVehicle();
    ['token' => $token] = app(CreateShareLink::class)->handle($owner, $vehicle, 7, null);

    // Action'ni chetlab, egalik to'g'ridan-to'g'ri tugatilgan holat.
    Ownership::query()->whereKey($ownership->getKey())->update(['status' => OwnershipStatus::Ended->value, 'ended_at' => now()]);

    try {
        app(ResolveShareLink::class)->handle($token);
        $this->fail('410 kutilgan edi');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(410);
    }
});

it('tasdiqlanmagan telefon bilan ro\'yxatdan o\'tgan odam admin taklifini avtomatik faol olmaydi', function (): void {
    ['workshop' => $workshop] = makeWorkshop();
    WorkshopMember::factory()->invite('+998935550011')->create(['workshop_id' => $workshop->getKey(), 'role' => WorkshopRole::Admin]);
    WorkshopMember::factory()->invite('+998935550022')->create(['workshop_id' => $workshop->getKey(), 'role' => WorkshopRole::Mechanic]);

    $adminInvitee = User::factory()->unverified()->create(['phone' => '+998935550011']);
    $mechanicInvitee = User::factory()->unverified()->create(['phone' => '+998935550022']);

    app(LinkPendingInvites::class)->handle($adminInvitee);
    app(LinkPendingInvites::class)->handle($mechanicInvitee);

    expect($adminInvitee->roleIn($workshop))->toBeNull()
        ->and($mechanicInvitee->roleIn($workshop))->toBe(WorkshopRole::Mechanic)
        ->and(WorkshopMember::query()->where('user_id', $adminInvitee->getKey())->value('active'))->toBeFalsy();
});

it('ustaxonasi yo\'q foydalanuvchi workshop paneliga kirib ustaxona ro\'yxatdan o\'tkaza oladi (FR-4.1)', function (): void {
    $user = User::factory()->create();

    expect($user->canAccessPanel(Filament::getPanel('workshop')))->toBeTrue()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse()
        ->and($user->getTenants(Filament::getPanel('workshop')))->toHaveCount(0);
});

it('vehicles.store throttle bilan cheklangan', function (): void {
    $user = User::factory()->create();

    for ($i = 0; $i < 10; $i++) {
        $this->actingAs($user)->post(route('vehicles.store'), [])->assertStatus(302);
    }

    $this->actingAs($user)->post(route('vehicles.store'), [])->assertStatus(429);
});
