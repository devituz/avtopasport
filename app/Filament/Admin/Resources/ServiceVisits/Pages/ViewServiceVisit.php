<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ServiceVisits\Pages;

use App\Filament\Admin\Resources\ServiceVisits\ServiceVisitResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewServiceVisit extends ViewRecord
{
    protected static string $resource = ServiceVisitResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }
}
