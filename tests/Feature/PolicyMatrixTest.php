<?php

declare(strict_types=1);

use App\Enums\DisputeStatus;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Enums\WorkshopStatus;
use App\Models\AuditLog;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleAccessGrant;
use Illuminate\Support\Facades\Gate;

/**
 * ARCHITECTURE §8 matritsasi uchun dunyo:
 *  - W: verified ustaxona (admin, mechanic = tashriflar yaratuvchisi, mechanic2)
 *  - W2: boshqa verified ustaxona (outsider); P: pending ustaxona (pendingMech); S: suspended (suspendedMech)
 *  - owner: V mashinaning joriy egasi; U: unclaimed mashina
 *  - V dagi tashriflar: draft, submitted, confirmed, confirmedOld (40 kun oldin), disputed (+ ochiq nizo)
 *
 * @return array<string, mixed>
 */
function policyWorld(): array
{
    $w = makeWorkshop();
    $w2 = makeWorkshop();
    $p = makeWorkshop(WorkshopStatus::Pending);
    $s = makeWorkshop(WorkshopStatus::Suspended);
    ['vehicle' => $vehicle, 'owner' => $owner, 'ownership' => $ownership] = makeOwnedVehicle();

    $visit = static fn (VisitStatus $status, array $extra = [], ?array $workshop = null): ServiceVisit => makeVisit(array_merge([
        'vehicle_id' => $vehicle->getKey(),
        'workshop_id' => ($workshop ?? $w)['workshop']->getKey(),
        'created_by_user_id' => ($workshop ?? $w)['mechanic']->getKey(),
    ], $extra), $status, confirmer: ($workshop ?? $w)['admin']);

    $disputed = $visit(VisitStatus::Disputed);
    $dispute = Dispute::factory()->create([
        'service_visit_id' => $disputed->getKey(),
        'opened_by_user_id' => $owner->getKey(),
        'status' => DisputeStatus::Open,
    ]);

    return [
        // foydalanuvchilar
        'superAdmin' => User::factory()->superAdmin()->create(),
        'moderator' => User::factory()->moderator()->create(),
        'stranger' => User::factory()->create(),
        'owner' => $owner,
        'adminW' => $w['admin'],
        'mechW' => $w['mechanic'],
        'mech2W' => memberOf($w['workshop'], WorkshopRole::Mechanic),
        'outsider' => $w2['mechanic'],
        'adminW2' => $w2['admin'],
        'pendingMech' => $p['mechanic'],
        'suspendedMech' => $s['mechanic'],
        // obyektlar
        'W' => $w['workshop'],
        'V' => $vehicle,
        'U' => Vehicle::factory()->create(),
        'ownership' => $ownership,
        'draft' => $visit(VisitStatus::Draft),
        'submitted' => $visit(VisitStatus::Submitted),
        'confirmed' => $visit(VisitStatus::Confirmed),
        'confirmedOld' => $visit(VisitStatus::Confirmed, ['confirmed_at' => now()->subDays(40)]),
        'disputed' => $disputed,
        'dispute' => $dispute,
        'draftS' => $visit(VisitStatus::Draft, workshop: $s),
        'auditLog' => AuditLog::factory()->create(),
        'AuditLog::class' => AuditLog::class,
    ];
}

dataset('policy matrix', [
    // VehiclePolicy::viewHistory
    ['moderator', 'viewHistory', 'V', true],
    ['superAdmin', 'viewHistory', 'V', true],
    ['owner', 'viewHistory', 'V', true],
    ['stranger', 'viewHistory', 'V', false],
    ['outsider', 'viewHistory', 'V', false],
    ['adminW', 'viewHistory', 'V', false],
    ['outsider', 'viewHistory', 'U', true],
    ['pendingMech', 'viewHistory', 'U', false],
    ['suspendedMech', 'viewHistory', 'U', false],
    ['stranger', 'viewHistory', 'U', false],
    // VehiclePolicy::viewBasic
    ['outsider', 'viewBasic', 'V', true],
    ['pendingMech', 'viewBasic', 'V', true],
    ['owner', 'viewBasic', 'V', true],
    ['moderator', 'viewBasic', 'V', true],
    ['stranger', 'viewBasic', 'V', false],
    // VehiclePolicy::manage
    ['owner', 'manage', 'V', true],
    ['stranger', 'manage', 'V', false],
    ['adminW', 'manage', 'V', false],
    ['moderator', 'manage', 'V', false],
    ['superAdmin', 'manage', 'V', false],
    // ServiceVisitPolicy::view
    ['owner', 'view', 'confirmed', true],
    ['adminW', 'view', 'confirmed', true],
    ['mech2W', 'view', 'confirmed', true],
    ['moderator', 'view', 'confirmed', true],
    ['outsider', 'view', 'confirmed', false],
    ['stranger', 'view', 'confirmed', false],
    ['owner', 'view', 'draft', false],
    ['mechW', 'view', 'draft', true],
    ['outsider', 'view', 'draft', false],
    // ServiceVisitPolicy::update
    ['mechW', 'update', 'draft', true],
    ['adminW', 'update', 'draft', true],
    ['mech2W', 'update', 'draft', false],
    ['owner', 'update', 'draft', false],
    ['superAdmin', 'update', 'draft', false],
    ['mechW', 'update', 'submitted', false],
    ['adminW', 'update', 'submitted', false],
    ['adminW', 'update', 'confirmed', false],
    ['superAdmin', 'update', 'confirmed', false],
    ['moderator', 'update', 'confirmed', false],
    ['superAdmin', 'update', 'disputed', false],
    // ServiceVisitPolicy::submit
    ['mechW', 'submit', 'draft', true],
    ['mech2W', 'submit', 'draft', true],
    ['outsider', 'submit', 'draft', false],
    ['owner', 'submit', 'draft', false],
    ['mechW', 'submit', 'submitted', false],
    ['suspendedMech', 'submit', 'draftS', false],
    // ServiceVisitPolicy::confirm / reject
    ['adminW', 'confirm', 'submitted', true],
    ['mechW', 'confirm', 'submitted', false],
    ['adminW2', 'confirm', 'submitted', false],
    ['superAdmin', 'confirm', 'submitted', false],
    ['moderator', 'confirm', 'submitted', false],
    ['adminW', 'confirm', 'draft', false],
    ['adminW', 'confirm', 'confirmed', false],
    ['adminW', 'reject', 'submitted', true],
    ['mechW', 'reject', 'submitted', false],
    ['adminW', 'reject', 'confirmed', false],
    // ServiceVisitPolicy::acknowledge / dispute
    ['owner', 'acknowledge', 'confirmed', true],
    ['owner', 'acknowledge', 'submitted', false],
    ['stranger', 'acknowledge', 'confirmed', false],
    ['adminW', 'acknowledge', 'confirmed', false],
    ['owner', 'dispute', 'confirmed', true],
    ['owner', 'dispute', 'confirmedOld', false],
    ['owner', 'dispute', 'disputed', false],
    ['owner', 'dispute', 'submitted', false],
    ['stranger', 'dispute', 'confirmed', false],
    ['adminW', 'dispute', 'confirmed', false],
    // ServiceVisitPolicy::delete — har doim false
    ['adminW', 'delete', 'draft', false],
    ['mechW', 'delete', 'draft', false],
    ['superAdmin', 'delete', 'draft', false],
    ['superAdmin', 'delete', 'confirmed', false],
    ['superAdmin', 'forceDelete', 'draft', false],
    // WorkshopPolicy
    ['adminW', 'manageMembers', 'W', true],
    ['mechW', 'manageMembers', 'W', false],
    ['adminW2', 'manageMembers', 'W', false],
    ['moderator', 'manageMembers', 'W', false],
    ['superAdmin', 'setStatus', 'W', true],
    ['moderator', 'setStatus', 'W', false],
    ['adminW', 'setStatus', 'W', false],
    // OwnershipPolicy::verify
    ['moderator', 'verify', 'ownership', true],
    ['superAdmin', 'verify', 'ownership', true],
    ['owner', 'verify', 'ownership', false],
    ['adminW', 'verify', 'ownership', false],
    // DisputePolicy::resolve
    ['moderator', 'resolve', 'dispute', true],
    ['superAdmin', 'resolve', 'dispute', true],
    ['owner', 'resolve', 'dispute', false],
    ['adminW', 'resolve', 'dispute', false],
    // AuditLogPolicy
    ['moderator', 'viewAny', 'AuditLog::class', true],
    ['superAdmin', 'viewAny', 'AuditLog::class', true],
    ['stranger', 'viewAny', 'AuditLog::class', false],
    ['adminW', 'viewAny', 'AuditLog::class', false],
    ['superAdmin', 'create', 'AuditLog::class', false],
    ['moderator', 'create', 'AuditLog::class', false],
    ['superAdmin', 'update', 'auditLog', false],
    ['superAdmin', 'delete', 'auditLog', false],
]);

it('policy matritsasi', function (string $actor, string $ability, string $subject, bool $expected): void {
    $world = policyWorld();

    expect(Gate::forUser($world[$actor])->allows($ability, $world[$subject]))->toBe($expected);
})->with('policy matrix');

it('aktiv grant boshqa ustaxonaga tarix va tasdiqlangan tashrifni ochadi, draftni emas', function (): void {
    $world = policyWorld();
    VehicleAccessGrant::factory()->create([
        'vehicle_id' => $world['V']->getKey(),
        'workshop_id' => $world['adminW2']->workshopMemberships()->value('workshop_id'),
        'granted_by_user_id' => $world['owner']->getKey(),
    ]);

    $gate = Gate::forUser($world['outsider']);

    expect($gate->allows('viewHistory', $world['V']))->toBeTrue()
        ->and($gate->allows('view', $world['confirmed']))->toBeTrue()
        ->and($gate->allows('view', $world['draft']))->toBeFalse()
        ->and($gate->allows('manage', $world['V']))->toBeFalse()
        ->and($gate->allows('update', $world['confirmed']))->toBeFalse();
});

it('faol bo\'lmagan a\'zolik hech qanday ustaxona huquqini bermaydi', function (): void {
    $world = policyWorld();
    $world['adminW']->workshopMemberships()->update(['active' => false]);

    $gate = Gate::forUser($world['adminW']);

    expect($gate->allows('confirm', $world['submitted']))->toBeFalse()
        ->and($gate->allows('manageMembers', $world['W']))->toBeFalse()
        ->and($gate->allows('view', $world['draft']))->toBeFalse();
});
