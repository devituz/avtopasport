<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Vehicles\Pages;

use App\Filament\Workshop\Pages\FindVehicle;
use App\Filament\Workshop\Resources\Vehicles\VehicleResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

final class ListVehicles extends ListRecords
{
    protected static string $resource = VehicleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('find')
                ->label(__('Mashinani topish'))
                ->icon('heroicon-o-qr-code')
                ->url(FindVehicle::getUrl()),
        ];
    }
}
