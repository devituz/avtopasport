<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\TransferStatus;
use App\Enums\VisitStatus;
use App\Models\Ownership;
use App\Models\OwnershipTransfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class GarageController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $recorded = [VisitStatus::Confirmed->value, VisitStatus::Disputed->value];

        $vehicles = Vehicle::query()
            ->whereHas('currentOwnership', static function (Builder $query) use ($user): void {
                $query->where('user_id', $user->getKey());
            })
            ->with([
                'currentOwnership',
                'plates' => static function (HasMany $query): void {
                    $query->whereNull('valid_to');
                },
            ])
            ->withCount([
                'visits as visits_count' => static function (Builder $query) use ($recorded): void {
                    $query->whereIn('status', $recorded);
                },
                'visits as anomalies_count' => static function (Builder $query) use ($recorded): void {
                    $query->whereIn('status', $recorded)->where('odometer_anomaly', true);
                },
                'visits as disputed_count' => static function (Builder $query): void {
                    $query->where('status', VisitStatus::Disputed->value);
                },
            ])
            ->withMax(['visits as last_km' => static function (Builder $query) use ($recorded): void {
                $query->whereIn('status', $recorded);
            }], 'odometer_km')
            ->withMax(['visits as last_visit_date' => static function (Builder $query) use ($recorded): void {
                $query->whereIn('status', $recorded);
            }], 'visit_date')
            ->latest('id')
            ->get()
            ->map(static function (Vehicle $vehicle): array {
                /** @var VehiclePlate|null $plate */
                $plate = $vehicle->plates->first();
                /** @var Ownership|null $ownership */
                $ownership = $vehicle->currentOwnership;

                return [
                    'public_id' => $vehicle->public_id,
                    'vin' => $vehicle->vin,
                    'brand' => $vehicle->brand,
                    'model' => $vehicle->model,
                    'year' => $vehicle->year,
                    'color' => $vehicle->color,
                    'status' => $vehicle->status->value,
                    'status_label' => $vehicle->status->label(),
                    'plate' => $plate?->plate,
                    'ownership_status' => $ownership?->status->value,
                    'ownership_status_label' => $ownership?->status->label(),
                    'visits_count' => (int) $vehicle->getAttribute('visits_count'),
                    'anomalies_count' => (int) $vehicle->getAttribute('anomalies_count'),
                    'disputed_count' => (int) $vehicle->getAttribute('disputed_count'),
                    'last_km' => $vehicle->getAttribute('last_km') !== null ? (int) $vehicle->getAttribute('last_km') : null,
                    'last_visit_date' => self::dateString($vehicle->getAttribute('last_visit_date')),
                ];
            })
            ->values()
            ->all();

        $incoming = OwnershipTransfer::query()
            ->where('status', TransferStatus::Initiated->value)
            ->where('expires_at', '>', now())
            ->where(static function (Builder $query) use ($user): void {
                $query->where('to_user_id', $user->getKey());

                if ($user->phone_verified_at !== null) {
                    $query->orWhere('to_phone', $user->phone);
                }
            })
            ->with('vehicle')
            ->latest('id')
            ->get()
            ->map(static fn (OwnershipTransfer $transfer): array => [
                'public_id' => $transfer->public_id,
                'expires_at' => $transfer->expires_at?->toIso8601String(),
                'vehicle' => [
                    'brand' => $transfer->vehicle->brand,
                    'model' => $transfer->vehicle->model,
                    'year' => $transfer->vehicle->year,
                    'vin' => $transfer->vehicle->vin,
                    'color' => $transfer->vehicle->color,
                ],
            ])
            ->values()
            ->all();

        return Inertia::render('Garage/Index', [
            'vehicles' => $vehicles,
            'incomingTransfers' => $incoming,
        ]);
    }

    private static function dateString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 10);
    }
}
