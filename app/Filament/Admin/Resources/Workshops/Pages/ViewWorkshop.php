<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Workshops\Pages;

use App\Filament\Admin\Resources\Workshops\WorkshopResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewWorkshop extends ViewRecord
{
    protected static string $resource = WorkshopResource::class;

    protected function getHeaderActions(): array
    {
        return [WorkshopResource::verifyAction(), WorkshopResource::setStatusAction()];
    }
}
