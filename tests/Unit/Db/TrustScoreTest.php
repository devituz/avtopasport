<?php

declare(strict_types=1);

use App\Enums\DisputeStatus;
use App\Enums\TrustLevel;
use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Models\Dispute;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Workshop;
use App\Support\TrustResult;
use App\Support\TrustScore;

/**
 * @param  array<string, mixed>  $attributes
 */
function trustVisit(
    WorkshopStatus $workshopStatus = WorkshopStatus::Verified,
    VisitStatus $status = VisitStatus::Confirmed,
    bool $ack = true,
    bool $evidence = true,
    array $attributes = [],
): ServiceVisit {
    $workshop = Workshop::factory()->create(['status' => $workshopStatus]);

    return makeVisit(array_merge([
        'workshop_id' => $workshop->getKey(),
        'visit_date' => now()->subDays(2)->toDateString(),
    ], $ack && $status !== VisitStatus::Draft && $status !== VisitStatus::Submitted ? ['owner_ack_at' => now()] : [], $attributes), $status, withEvidence: $evidence);
}

it('hamma shart bajarilganda 100 ball, high, bayroqsiz', function (): void {
    $result = TrustScore::for(trustVisit());

    expect($result)->toBeInstanceOf(TrustResult::class)
        ->and($result->score)->toBe(100)
        ->and($result->level)->toBe(TrustLevel::High)
        ->and($result->flags)->toBe([]);
});

it('egasi tasdiqlamagan va dalilsiz — medium (65)', function (): void {
    $result = TrustScore::for(trustVisit(ack: false, evidence: false));

    expect($result->score)->toBe(65)
        ->and($result->level)->toBe(TrustLevel::Medium)
        ->and($result->flags)->toEqualCanonicalizing(['no_owner_ack', 'no_evidence']);
});

it('tasdiqlanmagan ustaxona — workshop_unverified, 30 ball kam', function (WorkshopStatus $status): void {
    $result = TrustScore::for(trustVisit($status));

    expect($result->score)->toBe(70)
        ->and($result->flags)->toContain('workshop_unverified');
})->with([WorkshopStatus::Pending, WorkshopStatus::Suspended]);

it('past ball — low', function (): void {
    $result = TrustScore::for(trustVisit(WorkshopStatus::Pending, ack: false, evidence: false));

    expect($result->score)->toBe(35)
        ->and($result->level)->toBe(TrustLevel::Low);
});

it('bloklangan ustaxona — majburiy low', function (): void {
    $result = TrustScore::for(trustVisit(WorkshopStatus::Blocked));

    expect($result->level)->toBe(TrustLevel::Low)
        ->and($result->score)->toBeLessThan(TrustScore::MEDIUM_THRESHOLD)
        ->and($result->flags)->toContain('workshop_unverified', 'workshop_blocked');
});

it('self_confirmed — admin tasdig\'i ballari berilmaydi', function (): void {
    $result = TrustScore::for(trustVisit(attributes: ['self_confirmed' => true]));

    expect($result->score)->toBe(80)
        ->and($result->flags)->toContain('self_confirmed')
        ->and($result->flags)->not->toContain('not_confirmed');
});

it('tasdiqlanmagan (draft/submitted) — not_confirmed', function (VisitStatus $status): void {
    $result = TrustScore::for(trustVisit(status: $status));

    expect($result->flags)->toContain('not_confirmed', 'no_owner_ack')
        ->and($result->score)->toBe(30 + 15 + 15);
})->with([VisitStatus::Draft, VisitStatus::Submitted]);

it('kech kiritilgan — entered_late, 15 ball kam', function (): void {
    $result = TrustScore::for(trustVisit(attributes: ['entered_late' => true]));

    expect($result->score)->toBe(85)
        ->and($result->level)->toBe(TrustLevel::High)
        ->and($result->flags)->toBe(['entered_late']);
});

it('probeg anomaliyasi — majburiy low va ball 39 dan oshmaydi', function (): void {
    $result = TrustScore::for(trustVisit(attributes: ['odometer_anomaly' => true]));

    expect($result->level)->toBe(TrustLevel::Low)
        ->and($result->score)->toBeLessThanOrEqual(TrustScore::MEDIUM_THRESHOLD - 1)
        ->and($result->flags)->toContain('odometer_anomaly');
});

it('ochiq nizo — majburiy low', function (DisputeStatus $status): void {
    $visit = trustVisit(status: VisitStatus::Disputed);
    Dispute::factory()->create([
        'service_visit_id' => $visit->getKey(),
        'opened_by_user_id' => User::factory(),
        'status' => $status,
    ]);

    $result = TrustScore::for($visit->refresh());

    expect($result->level)->toBe(TrustLevel::Low)
        ->and($result->score)->toBeLessThan(TrustScore::MEDIUM_THRESHOLD)
        ->and($result->flags)->toContain('open_dispute');
})->with([DisputeStatus::Open, DisputeStatus::WorkshopResponded]);

it('yopilgan nizolar bayroq beradi, lekin majburiy low emas', function (DisputeStatus $status, string $flag): void {
    $visit = trustVisit();
    // Nizo yopilgan: tashrif yana confirmed holatida.
    Dispute::factory()->create([
        'service_visit_id' => $visit->getKey(),
        'opened_by_user_id' => User::factory(),
        'status' => $status,
        'resolved_at' => now(),
    ]);

    $result = TrustScore::for($visit->refresh());

    expect($result->flags)->toContain($flag)
        ->and($result->flags)->not->toContain('open_dispute')
        ->and($result->level)->toBe(TrustLevel::High);
})->with([
    'rad etilgan' => [DisputeStatus::Rejected, 'dispute_rejected'],
    'qanoatlantirilgan' => [DisputeStatus::Upheld, 'dispute_upheld'],
]);

it('tuzatish yozuvi bor — corrected', function (): void {
    $original = trustVisit();
    makeVisit([
        'vehicle_id' => $original->vehicle_id,
        'workshop_id' => $original->workshop_id,
        'amends_visit_id' => $original->getKey(),
    ]);

    expect(TrustScore::for($original->refresh())->flags)->toContain('corrected');
});

it('eager-load qilingan munosabatlar bilan ham bir xil natija', function (): void {
    $visit = trustVisit(ack: false);
    $fresh = ServiceVisit::query()->with(['workshop', 'evidence', 'disputes', 'correction'])->findOrFail($visit->getKey());

    expect(TrustScore::for($fresh)->toArray())->toBe(TrustScore::for($visit)->toArray());
});

it('ServiceVisit::trust() TrustScore::for bilan bir xil', function (): void {
    $visit = trustVisit(ack: false);

    expect($visit->trust()->toArray())->toBe(TrustScore::for($visit)->toArray());
});

it('toArray kontrakt formatida', function (): void {
    expect(TrustScore::for(trustVisit(ack: false))->toArray())->toBe([
        'score' => 80,
        'level' => 'high',
        'flags' => ['no_owner_ack'],
    ]);
});

it('levelFor chegaralari', function (int $score, TrustLevel $level): void {
    expect(TrustScore::levelFor($score))->toBe($level);
})->with([
    [100, TrustLevel::High],
    [70, TrustLevel::High],
    [69, TrustLevel::Medium],
    [40, TrustLevel::Medium],
    [39, TrustLevel::Low],
    [0, TrustLevel::Low],
]);
