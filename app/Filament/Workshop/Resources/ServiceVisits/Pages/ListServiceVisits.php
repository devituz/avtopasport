<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits\Pages;

use App\Filament\Workshop\Pages\FindVehicle;
use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

final class ListServiceVisits extends ListRecords
{
    protected static string $resource = ServiceVisitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('find')
                ->label(__('Mashinani topish'))
                ->icon('heroicon-o-magnifying-glass')
                ->color('gray')
                ->url(FindVehicle::getUrl()),
            Action::make('create')
                ->label(__('Yangi tashrif'))
                ->icon('heroicon-o-plus')
                ->visible(static fn (): bool => ServiceVisitResource::canCreate())
                ->url(ServiceVisitResource::getUrl('create')),
        ];
    }
}
