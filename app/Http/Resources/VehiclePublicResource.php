<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Vehicle;
use App\Support\PlateMasker;
use App\Support\VehiclePhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Xaridor (mehmon) uchun mashina ma'lumoti (TZ §4): davlat raqami maskalangan,
 * egalar soni bor, egasi haqida hech qanday ma'lumot yo'q.
 *
 * @property Vehicle $resource
 */
final class VehiclePublicResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $vehicle = $this->resource;

        return [
            'public_id' => $vehicle->public_id,
            'vin' => $vehicle->vin,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
            'year' => $vehicle->year,
            'color' => $vehicle->color,
            'engine' => $vehicle->engine,
            'status' => $vehicle->status->value,
            'status_label' => $vehicle->status->label(),
            'plate' => PlateMasker::mask($vehicle->currentPlate()?->plate),
            'owners_count' => $vehicle->ownersCount(),
            // Egasi yuklagan rasm (imzolangan URL, egasi haqida ma'lumotsiz) yoki null.
            'photo' => VehiclePhoto::urls($vehicle),
        ];
    }
}
