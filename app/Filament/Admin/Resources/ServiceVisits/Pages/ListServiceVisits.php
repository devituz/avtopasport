<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ServiceVisits\Pages;

use App\Filament\Admin\Resources\ServiceVisits\ServiceVisitResource;
use Filament\Resources\Pages\ListRecords;

final class ListServiceVisits extends ListRecords
{
    protected static string $resource = ServiceVisitResource::class;
}
