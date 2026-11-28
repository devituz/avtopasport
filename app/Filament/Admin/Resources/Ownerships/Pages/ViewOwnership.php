<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Ownerships\Pages;

use App\Filament\Admin\Resources\Ownerships\OwnershipResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewOwnership extends ViewRecord
{
    protected static string $resource = OwnershipResource::class;

    protected function getHeaderActions(): array
    {
        return [OwnershipResource::documentAction(), OwnershipResource::approveAction(), OwnershipResource::rejectAction()];
    }
}
