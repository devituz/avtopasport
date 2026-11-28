<?php

declare(strict_types=1);

use App\Enums\VisitStatus;
use App\Models\ServiceVisit;
use App\Models\Vehicle;
use App\Support\OdometerGuard;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->vehicle = Vehicle::factory()->create();
    $this->baseDate = Carbon::parse('2026-06-01');
});

function odometerVisit(Vehicle $vehicle, string $date, int $km, VisitStatus $status = VisitStatus::Confirmed): ServiceVisit
{
    return makeVisit([
        'vehicle_id' => $vehicle->getKey(),
        'visit_date' => $date,
        'odometer_km' => $km,
    ], $status);
}

it('yozuvlar bo\'lmasa anomaliya yo\'q', function (): void {
    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 10_000))->toBeFalse();
});

it('oldingi tasdiqlangan yozuvdan kam km — anomaliya', function (): void {
    odometerVisit($this->vehicle, '2026-05-01', 50_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 49_999))->toBeTrue();
});

it('teng yoki ko\'p km — anomaliya emas', function (int $km): void {
    odometerVisit($this->vehicle, '2026-05-01', 50_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, $km))->toBeFalse();
})->with([50_000, 50_001, 120_000]);

it('xuddi shu sanadagi yozuv ham hisobga olinadi', function (): void {
    odometerVisit($this->vehicle, '2026-06-01', 50_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeTrue();
});

it('e\'tiroz bildirilgan (disputed) yozuv ham hisobga olinadi', function (): void {
    odometerVisit($this->vehicle, '2026-05-01', 50_000, VisitStatus::Disputed);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeTrue();
});

it('draft va submitted yozuvlar hisobga olinmaydi', function (VisitStatus $status): void {
    odometerVisit($this->vehicle, '2026-05-01', 90_000, $status);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeFalse();
})->with([VisitStatus::Draft, VisitStatus::Submitted]);

it('keyingi sanadagi yozuv hisobga olinmaydi', function (): void {
    odometerVisit($this->vehicle, '2026-07-01', 90_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeFalse();
});

it('boshqa mashinaning yozuvlari hisobga olinmaydi', function (): void {
    odometerVisit(Vehicle::factory()->create(), '2026-05-01', 90_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeFalse();
});

it('ignoreVisitId tekshirilayotgan yozuvning o\'zini chiqarib tashlaydi', function (): void {
    $visit = odometerVisit($this->vehicle, '2026-06-01', 90_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000))->toBeTrue()
        ->and(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 40_000, (int) $visit->getKey()))->toBeFalse();
});

it('bir nechta yozuvdan eng kattasi olinadi', function (): void {
    odometerVisit($this->vehicle, '2026-01-01', 30_000);
    odometerVisit($this->vehicle, '2026-03-01', 70_000);
    odometerVisit($this->vehicle, '2026-05-01', 60_000);

    expect(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 65_000))->toBeTrue()
        ->and(OdometerGuard::isAnomalous($this->vehicle, $this->baseDate, 70_000))->toBeFalse();
});
