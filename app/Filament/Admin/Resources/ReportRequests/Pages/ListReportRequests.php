<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\ReportRequests\Pages;

use App\Filament\Admin\Resources\ReportRequests\ReportRequestResource;
use Filament\Resources\Pages\ListRecords;

final class ListReportRequests extends ListRecords
{
    protected static string $resource = ReportRequestResource::class;
}
