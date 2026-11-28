<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Ownerships\Pages;

use App\Filament\Admin\Resources\Ownerships\OwnershipResource;
use Filament\Resources\Pages\ListRecords;

final class ListOwnerships extends ListRecords
{
    protected static string $resource = OwnershipResource::class;
}
