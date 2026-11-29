<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\ServiceVisits\Pages;

use App\Filament\Workshop\Resources\ServiceVisits\ServiceVisitResource;
use App\Filament\Workshop\Resources\ServiceVisits\VisitActions;
use App\Models\ServiceVisit;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * Tashrifni ko'rish (infolist). `draft`dan boshqa holatlar faqat shu yerda ko'rinadi — tahrir yo'q.
 */
final class ViewServiceVisit extends ViewRecord
{
    protected static string $resource = ServiceVisitResource::class;

    public function getTitle(): string
    {
        /** @var ServiceVisit $record */
        $record = $this->getRecord();
        $vehicle = $record->vehicle;

        return sprintf('%s %s · %s', $vehicle->brand, $vehicle->model, $record->visit_date->format('d.m.Y'));
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()->label(__('Tahrirlash'))->icon('heroicon-o-pencil'),
            VisitActions::submit(),
            VisitActions::confirm(),
            VisitActions::reject(),
            VisitActions::correction(),
        ];
    }
}
