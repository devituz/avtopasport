<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Disputes\Pages;

use App\Filament\Workshop\Resources\Disputes\DisputeResource;
use Filament\Resources\Pages\ListRecords;

final class ListDisputes extends ListRecords
{
    protected static string $resource = DisputeResource::class;
}
