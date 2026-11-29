<?php

declare(strict_types=1);

namespace App\Actions\Vehicles;

use App\Enums\OwnershipStatus;
use App\Enums\VehicleStatus;
use App\Exceptions\DomainException;
use App\Models\Ownership;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Models\Workshop;
use App\Support\AuditLogger;
use App\Support\PlateNormalizer;
use App\Support\SupportContact;
use App\Support\VinValidator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Yangi pasport. Ustaxona berilsa — `unclaimed`, aks holda — `claimed` + egalik (pending_verification).
 */
final class RegisterVehicle
{
    /**
     * @param  array{vin: string, brand: string, model: string, year: int|string, color: string, engine?: string|null, plate?: string|null}  $data
     */
    public function handle(User $actor, array $data, ?Workshop $workshop = null): Vehicle
    {
        $vin = VinValidator::normalize((string) ($data['vin'] ?? ''));

        if (! VinValidator::isValid($vin)) {
            throw new DomainException(__("VIN noto'g'ri: 17 ta belgi, faqat lotin harflari va raqamlar bo'lishi kerak."));
        }

        $year = (int) ($data['year'] ?? 0);
        $maxYear = (int) now()->year + 1;

        if ($year < 1980 || $year > $maxYear) {
            throw new DomainException(__("Ishlab chiqarilgan yil 1980 dan :max gacha bo'lishi kerak.", ['max' => $maxYear]));
        }

        foreach (['brand' => __('Marka'), 'model' => __('Model'), 'color' => __('Rang')] as $field => $label) {
            if (trim((string) ($data[$field] ?? '')) === '') {
                throw new DomainException(__(':field kiritilishi shart.', ['field' => $label]));
            }
        }

        if ($workshop !== null && ! $workshop->isOperational()) {
            throw new DomainException(__('Ustaxona faol emas, yangi pasport yarata olmaydi.'));
        }

        $plate = PlateNormalizer::normalize((string) ($data['plate'] ?? ''));

        if ($plate !== '' && ! PlateNormalizer::isValid($plate)) {
            throw new DomainException(PlateNormalizer::formatMessage());
        }

        try {
            return DB::transaction(function () use ($actor, $data, $workshop, $vin, $year, $plate): Vehicle {
                $this->ensureVinIsFree($vin);

                // Raqamni "egallash"ga yo'l qo'yilmaydi: joriy raqam butun tizimda bitta mashinaga tegishli.
                if (PlateNormalizer::isTakenByAnother($plate)) {
                    throw new DomainException(PlateNormalizer::takenMessage());
                }

                $vehicle = Vehicle::query()->create([
                    'vin' => $vin,
                    'brand' => trim((string) $data['brand']),
                    'model' => trim((string) $data['model']),
                    'year' => $year,
                    'color' => trim((string) $data['color']),
                    'engine' => isset($data['engine']) && trim((string) $data['engine']) !== '' ? trim((string) $data['engine']) : null,
                    'status' => $workshop !== null ? VehicleStatus::Unclaimed : VehicleStatus::Claimed,
                    'created_by_workshop_id' => $workshop?->getKey(),
                    'created_by_user_id' => $actor->getKey(),
                ]);

                if ($plate !== '') {
                    VehiclePlate::query()->create([
                        'vehicle_id' => $vehicle->getKey(),
                        'plate' => $plate,
                        'valid_from' => now()->toDateString(),
                    ]);
                }

                AuditLogger::log('vehicle.registered', $vehicle, null, [
                    'vin' => $vehicle->vin,
                    'status' => $vehicle->status,
                    'workshop_id' => $workshop?->getKey(),
                    'plate' => $plate !== '' ? $plate : null,
                    'check_digit_ok' => VinValidator::checkDigitMatches($vin),
                ], $actor);

                if ($workshop === null) {
                    $ownership = Ownership::query()->create([
                        'vehicle_id' => $vehicle->getKey(),
                        'user_id' => $actor->getKey(),
                        'status' => OwnershipStatus::PendingVerification,
                        'started_at' => now(),
                    ]);

                    AuditLogger::log('ownership.claimed', $ownership, null, [
                        'vehicle_id' => $vehicle->getKey(),
                        'user_id' => $actor->getKey(),
                        'status' => $ownership->status,
                    ], $actor);
                }

                return $vehicle;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new DomainException(PlateNormalizer::isActivePlateViolation($e) ? PlateNormalizer::takenMessage() : __('Bu VIN band.'));
        }
    }

    private function ensureVinIsFree(string $vin): void
    {
        /** @var Vehicle|null $existing */
        $existing = Vehicle::query()->where('vin', $vin)->first();

        if ($existing === null) {
            return;
        }

        if ($existing->isUnclaimed()) {
            throw new DomainException(__("Bu mashinaning tarixi bor, o'zingizga biriktirasizmi?"));
        }

        throw new DomainException(SupportContact::vinTakenMessage());
    }
}
