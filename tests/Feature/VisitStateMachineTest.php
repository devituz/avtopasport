<?php

declare(strict_types=1);

use App\Actions\Services\ConfirmVisit;
use App\Actions\Services\CreateVisit;
use App\Actions\Services\RejectVisit;
use App\Actions\Services\SubmitVisit;
use App\Actions\Services\UpdateDraftVisit;
use App\Enums\VisitStatus;
use App\Enums\WorkshopStatus;
use App\Exceptions\DomainException;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\VisitConfirmed;
use Illuminate\Support\Facades\Notification;

/** Ruxsat etilgan o'tishlar (ARCHITECTURE §3, TZ). */
const ALLOWED_VISIT_TRANSITIONS = [
    'draft' => ['submitted'],
    'submitted' => ['confirmed', 'draft'],
    'confirmed' => ['disputed'],
    'disputed' => ['confirmed'],
];

dataset('visit transitions', function (): array {
    $rows = [];

    foreach (VisitStatus::cases() as $from) {
        foreach (VisitStatus::cases() as $to) {
            if ($from === $to) {
                continue;
            }

            $rows["{$from->value} -> {$to->value}"] = [$from, $to, in_array($to->value, ALLOWED_VISIT_TRANSITIONS[$from->value], true)];
        }
    }

    return $rows;
});

describe('VisitStatus::canTransitionTo', function (): void {
    it('o\'tish jadvaliga mos', function (VisitStatus $from, VisitStatus $to, bool $allowed): void {
        expect($from->canTransitionTo($to))->toBe($allowed);
    })->with('visit transitions');

    it('faqat confirmed va disputed immutable', function (): void {
        expect(VisitStatus::Draft->isImmutable())->toBeFalse()
            ->and(VisitStatus::Submitted->isImmutable())->toBeFalse()
            ->and(VisitStatus::Confirmed->isImmutable())->toBeTrue()
            ->and(VisitStatus::Disputed->isImmutable())->toBeTrue();
    });
});

describe('model darajasida', function (): void {
    it('ruxsat etilgan o\'tish saqlanadi, taqiqlangani DomainException tashlaydi', function (VisitStatus $from, VisitStatus $to, bool $allowed): void {
        $visit = makeVisit(status: $from);

        if (! $allowed) {
            expect(fn () => $visit->update(['status' => $to]))->toThrow(DomainException::class);
            expect($visit->fresh()->status)->toBe($from);

            return;
        }

        $visit->update(['status' => $to]);
        expect($visit->fresh()->status)->toBe($to);
    })->with('visit transitions');
});

describe('Action darajasida', function (): void {
    beforeEach(function (): void {
        Notification::fake();
        ['workshop' => $this->workshop, 'admin' => $this->admin, 'mechanic' => $this->mechanic] = makeWorkshop();
        $this->vehicle = Vehicle::factory()->create();
    });

    function createDraft(object $test, array $data = []): ServiceVisit
    {
        return app(CreateVisit::class)->handle($test->mechanic, $test->workshop, $test->vehicle, array_merge([
            'visit_date' => now()->subDay()->toDateString(),
            'odometer_km' => 85_000,
            'workshop_note' => 'Navbatdagi xizmat',
            'items' => visitItems(),
        ], $data));
    }

    it('CreateVisit draft yaratadi', function (): void {
        $visit = createDraft($this);

        expect($visit->status)->toBe(VisitStatus::Draft)
            ->and($visit->items()->count())->toBe(1)
            ->and($visit->created_by_user_id)->toBe($this->mechanic->getKey());
    });

    it('to\'liq yo\'l: draft -> submitted -> confirmed', function (): void {
        $visit = createDraft($this);

        app(SubmitVisit::class)->handle($this->mechanic, $visit);
        expect($visit->fresh()->status)->toBe(VisitStatus::Submitted)
            ->and($visit->fresh()->submitted_at)->not->toBeNull();

        app(ConfirmVisit::class)->handle($this->admin, $visit);
        $visit->refresh();

        expect($visit->status)->toBe(VisitStatus::Confirmed)
            ->and($visit->confirmed_by_user_id)->toBe($this->admin->getKey())
            ->and($visit->confirmed_at)->not->toBeNull()
            ->and($visit->self_confirmed)->toBeFalse();
    });

    it('admin o\'zi yaratgan tashrifni tasdiqlasa self_confirmed=true', function (): void {
        $visit = app(CreateVisit::class)->handle($this->admin, $this->workshop, $this->vehicle, [
            'visit_date' => now()->toDateString(),
            'odometer_km' => 1000,
            'items' => visitItems(),
        ]);

        app(SubmitVisit::class)->handle($this->admin, $visit);
        app(ConfirmVisit::class)->handle($this->admin, $visit);

        expect($visit->fresh()->self_confirmed)->toBeTrue();
    });

    it('tasdiqlanganda egasiga notification ketadi', function (): void {
        ['vehicle' => $vehicle, 'owner' => $owner] = makeOwnedVehicle();
        $this->vehicle = $vehicle;
        $visit = createDraft($this);

        app(SubmitVisit::class)->handle($this->mechanic, $visit);
        app(ConfirmVisit::class)->handle($this->admin, $visit);

        Notification::assertSentTo($owner, VisitConfirmed::class);
    });

    it('ishlarsiz tashrifni yuborib bo\'lmaydi', function (): void {
        $visit = createDraft($this, ['items' => []]);

        expect(fn () => app(SubmitVisit::class)->handle($this->mechanic, $visit))->toThrow(DomainException::class);
        expect($visit->fresh()->status)->toBe(VisitStatus::Draft);
    });

    it('draftni to\'g\'ridan-to\'g\'ri tasdiqlab bo\'lmaydi', function (): void {
        $visit = createDraft($this);

        expect(fn () => app(ConfirmVisit::class)->handle($this->admin, $visit))->toThrow(DomainException::class);
    });

    it('usta (mechanic) tasdiqlay olmaydi', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect(fn () => app(ConfirmVisit::class)->handle($this->mechanic, $visit))->toThrow(DomainException::class);
        expect($visit->fresh()->status)->toBe(VisitStatus::Submitted);
    });

    it('boshqa ustaxona admini tasdiqlay olmaydi', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);
        $otherAdmin = makeWorkshop()['admin'];

        expect(fn () => app(ConfirmVisit::class)->handle($otherAdmin, $visit))->toThrow(DomainException::class);
    });

    it('tasdiqlangan tashrifni qayta tasdiqlab yoki yuborib bo\'lmaydi', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);
        app(ConfirmVisit::class)->handle($this->admin, $visit);

        expect(fn () => app(ConfirmVisit::class)->handle($this->admin, $visit))->toThrow(DomainException::class)
            ->and(fn () => app(SubmitVisit::class)->handle($this->mechanic, $visit))->toThrow(DomainException::class)
            ->and(fn () => app(RejectVisit::class)->handle($this->admin, $visit, 'sabab'))->toThrow(DomainException::class);
    });

    it('reject: submitted -> draft, sabab saqlanadi, qayta yuborish mumkin', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        app(RejectVisit::class)->handle($this->admin, $visit, 'Probeg noto\'g\'ri');
        $visit->refresh();

        expect($visit->status)->toBe(VisitStatus::Draft)
            ->and($visit->rejected_reason)->toBe('Probeg noto\'g\'ri')
            ->and($visit->submitted_at)->toBeNull();

        app(UpdateDraftVisit::class)->handle($this->mechanic, $visit, ['odometer_km' => 86_000]);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect($visit->fresh()->status)->toBe(VisitStatus::Submitted)
            ->and($visit->fresh()->odometer_km)->toBe(86_000)
            ->and($visit->fresh()->rejected_reason)->toBeNull();
    });

    it('reject sababsiz bo\'lmaydi', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect(fn () => app(RejectVisit::class)->handle($this->admin, $visit, '   '))->toThrow(DomainException::class);
    });

    it('draft bo\'lmagan tashrifni UpdateDraftVisit tahrirlamaydi', function (): void {
        $visit = createDraft($this);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect(fn () => app(UpdateDraftVisit::class)->handle($this->mechanic, $visit, ['odometer_km' => 1]))
            ->toThrow(DomainException::class);
    });

    it('30 kundan eski sana — entered_late', function (int $daysAgo, bool $late): void {
        $visit = createDraft($this, ['visit_date' => now()->subDays($daysAgo)->toDateString()]);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect($visit->fresh()->entered_late)->toBe($late);
    })->with([
        'bugun' => [0, false],
        '30 kun' => [30, false],
        '31 kun' => [31, true],
        '60 kun' => [60, true],
    ]);

    it('yuborishda probeg anomaliyasi belgilanadi', function (): void {
        makeVisit([
            'vehicle_id' => $this->vehicle->getKey(),
            'visit_date' => now()->subDays(10)->toDateString(),
            'odometer_km' => 100_000,
        ], VisitStatus::Confirmed);

        $visit = createDraft($this, ['odometer_km' => 90_000]);
        app(SubmitVisit::class)->handle($this->mechanic, $visit);

        expect($visit->fresh()->odometer_anomaly)->toBeTrue();
    });

    it('to\'xtatilgan ustaxonada tashrif yaratib/yuborib bo\'lmaydi', function (): void {
        $visit = createDraft($this);
        $this->workshop->update(['status' => WorkshopStatus::Suspended]);

        expect(fn () => app(SubmitVisit::class)->handle($this->mechanic, $visit))->toThrow(DomainException::class)
            ->and(fn () => createDraft($this))->toThrow(DomainException::class);
    });

    it('ustaxona a\'zosi bo\'lmagan foydalanuvchi tashrif yarata olmaydi', function (): void {
        $this->mechanic = User::factory()->create();

        expect(fn () => createDraft($this))->toThrow(DomainException::class);
    });

    it('kelajakdagi sana qabul qilinmaydi', function (): void {
        expect(fn () => createDraft($this, ['visit_date' => now()->addDay()->toDateString()]))->toThrow(DomainException::class);
    });
});
