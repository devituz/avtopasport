<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Vehicles\Pages;

use App\Filament\Workshop\Pages\RedeemGrant;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Resources\Vehicles\VehicleResource;
use App\Models\Vehicle;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Gate;

final class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;

    public function getTitle(): string
    {
        /** @var Vehicle $record */
        $record = $this->getRecord();

        return $record->brand.' '.$record->model.' · '.$record->year;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openVisit')
                ->label('Tashrif ochish')
                ->icon('heroicon-o-plus')
                ->visible(static fn (): bool => ServiceVisitResource::canCreate())
                ->url(fn (): string => ServiceVisitResource::getUrl('create', ['vehicle' => $this->getRecord()->getAttribute('public_id')])),
            Action::make('redeemGrant')
                ->label('Ruxsat kodini kiritish')
                ->icon('heroicon-o-key')
                ->color('gray')
                ->visible(fn (): bool => Gate::denies('viewHistory', $this->getRecord()))
                ->url(fn (): string => RedeemGrant::getUrl(['vin' => $this->getRecord()->getAttribute('vin')])),
        ];
    }
}
