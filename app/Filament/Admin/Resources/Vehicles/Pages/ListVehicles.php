<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Vehicles\Pages;

use App\Filament\Admin\Resources\Vehicles\VehicleResource;
use Filament\Resources\Pages\ListRecords;

final class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;
}
