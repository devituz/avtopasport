<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Workshops\Pages;

use App\Filament\Admin\Resources\Workshops\WorkshopResource;
use Filament\Resources\Pages\ListRecords;

final class ListWorkshops extends ListRecords
{
    protected static string $resource = WorkshopResource::class;
}
