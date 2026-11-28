<?php

declare(strict_types=1);

use App\Actions\Services\UpdateDraftVisit;
use App\Enums\VisitStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\DomainException;
use App\Models\ServiceEvidence;
use App\Models\ServiceItem;
use App\Models\ServiceVisit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

dataset('locked statuses', [
    'confirmed' => [VisitStatus::Confirmed],
    'disputed' => [VisitStatus::Disputed],
]);

dataset('locked fields', [
    'odometer_km' => ['odometer_km', 1],
    'visit_date' => ['visit_date', '2020-01-01'],
    'workshop_note' => ['workshop_note', 'o\'zgartirildi'],
    'workshop_id' => ['workshop_id', null],
    'vehicle_id' => ['vehicle_id', null],
    'confirmed_at' => ['confirmed_at', '2020-01-01 10:00:00'],
    'self_confirmed' => ['self_confirmed', true],
    'odometer_anomaly' => ['odometer_anomaly', true],
    'entered_late' => ['entered_late', true],
]);

beforeEach(function (): void {
    ['workshop' => $this->workshop, 'admin' => $this->admin, 'mechanic' => $this->mechanic] = makeWorkshop();
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->moderator = User::factory()->moderator()->create();
});

function lockedVisit(object $test, VisitStatus $status): ServiceVisit
{
    return makeVisit([
        'workshop_id' => $test->workshop->getKey(),
        'created_by_user_id' => $test->mechanic->getKey(),
        'odometer_km' => 120_000,
    ], $status, withEvidence: true, confirmer: $test->admin);
}

describe('model darajasida', function (): void {
    it('tasdiqlangan tashrif maydonini o\'zgartirib bo\'lmaydi', function (VisitStatus $status, string $field, mixed $value): void {
        $visit = lockedVisit($this, $status);
        $value ??= ServiceVisit::factory()->create()->getAttribute($field);
        $before = $visit->getRawOriginal($field);

        // super_admin sessiyasida ham.
        $this->actingAs($this->superAdmin);

        expect(fn () => $visit->update([$field => $value]))->toThrow(DomainException::class);
        expect($visit->fresh()->getRawOriginal($field))->toBe($before);
    })->with('locked statuses')->with('locked fields');

    it('owner_ack_at ni o\'zgartirish mumkin', function (VisitStatus $status): void {
        $visit = lockedVisit($this, $status);

        $visit->update(['owner_ack_at' => now()]);

        expect($visit->fresh()->owner_ack_at)->not->toBeNull();
    })->with('locked statuses');

    it('status bilan birga boshqa maydon o\'zgarmaydi', function (): void {
        $visit = lockedVisit($this, VisitStatus::Confirmed);

        expect(fn () => $visit->update(['status' => VisitStatus::Disputed, 'odometer_km' => 1]))->toThrow(DomainException::class);
        expect($visit->fresh()->status)->toBe(VisitStatus::Confirmed);
    });

    it('tasdiqlangan tashrifni o\'chirib bo\'lmaydi', function (VisitStatus $status): void {
        $visit = lockedVisit($this, $status);

        expect(fn () => $visit->delete())->toThrow(DomainException::class);
        expect(ServiceVisit::query()->whereKey($visit->getKey())->exists())->toBeTrue();
    })->with('locked statuses')->with([VisitStatus::Submitted]);

    it('yuborilgan/tasdiqlangan tashrif ishlarini qo\'shib, o\'zgartirib, o\'chirib bo\'lmaydi', function (VisitStatus $status): void {
        $visit = lockedVisit($this, $status);
        /** @var ServiceItem $item */
        $item = $visit->items()->firstOrFail();

        expect(fn () => $item->update(['description' => 'yangi']))->toThrow(DomainException::class)
            ->and(fn () => $item->delete())->toThrow(DomainException::class)
            ->and(fn () => ServiceItem::factory()->create(['service_visit_id' => $visit->getKey()]))->toThrow(DomainException::class);
    })->with('locked statuses');

    it('tasdiqlangan tashrifga dalil qo\'shib, dalilni o\'zgartirib, o\'chirib bo\'lmaydi', function (VisitStatus $status): void {
        $visit = lockedVisit($this, $status);
        /** @var ServiceEvidence $evidence */
        $evidence = $visit->evidence()->firstOrFail();

        expect(fn () => ServiceEvidence::factory()->create(['service_visit_id' => $visit->getKey()]))->toThrow(DomainException::class)
            ->and(fn () => $evidence->update(['original_name' => 'x.jpg']))->toThrow(DomainException::class)
            ->and(fn () => $evidence->delete())->toThrow(DomainException::class);
    })->with('locked statuses');

    it('UpdateDraftVisit ham tasdiqlangan tashrifni o\'zgartirmaydi (super_admin uchun ham)', function (VisitStatus $status): void {
        $visit = lockedVisit($this, $status);

        expect(fn () => app(UpdateDraftVisit::class)->handle($this->superAdmin, $visit, ['odometer_km' => 1]))
            ->toThrow(DomainException::class);
        expect($visit->fresh()->odometer_km)->toBe(120_000);
    })->with('locked statuses');

    it('draft esa tahrirlanadi (nazorat)', function (): void {
        $visit = makeVisit(['workshop_id' => $this->workshop->getKey()]);

        $visit->update(['odometer_km' => 5]);
        $visit->items()->firstOrFail()->update(['description' => 'yangi']);

        expect($visit->fresh()->odometer_km)->toBe(5);
    });
});

describe('policy darajasida', function (): void {
    it('hech kim tasdiqlangan tashrifni update qila olmaydi', function (VisitStatus $status, string $who): void {
        $visit = lockedVisit($this, $status);
        $user = match ($who) {
            'super_admin' => $this->superAdmin,
            'moderator' => $this->moderator,
            'admin' => $this->admin,
            'creator' => $this->mechanic,
            'super_admin a\'zo' => memberOf($this->workshop, WorkshopRole::Admin, $this->superAdmin),
        };

        expect(Gate::forUser($user)->allows('update', $visit))->toBeFalse()
            ->and(Gate::forUser($user)->allows('delete', $visit))->toBeFalse()
            ->and(Gate::forUser($user)->allows('forceDelete', $visit))->toBeFalse();
    })->with('locked statuses')->with(['super_admin', 'moderator', 'admin', 'creator', 'super_admin a\'zo']);

    it('delete hatto draft uchun ham har doim false', function (): void {
        $visit = makeVisit([
            'workshop_id' => $this->workshop->getKey(),
            'created_by_user_id' => $this->mechanic->getKey(),
        ]);

        foreach ([$this->superAdmin, $this->moderator, $this->admin, $this->mechanic] as $user) {
            expect(Gate::forUser($user)->allows('delete', $visit))->toBeFalse();
        }
    });
});

it('Postgres trigger: to\'g\'ridan-to\'g\'ri SQL UPDATE ham rad etiladi', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Trigger faqat PostgreSQL da (SQLite testlarida himoya model darajasida).');
    }

    $visit = lockedVisit($this, VisitStatus::Confirmed);

    expect(inSavepoint(fn () => DB::table('service_visits')->where('id', $visit->getKey())->update(['odometer_km' => 1])))
        ->toThrow(QueryException::class);
});
