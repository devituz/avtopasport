<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Disputes\Pages;

use App\Filament\Workshop\Resources\Disputes\DisputeResource;
use Filament\Resources\Pages\ViewRecord;

final class ViewDispute extends ViewRecord
{
    protected static string $resource = DisputeResource::class;

    public function getTitle(): string
    {
        return __('Nizo');
    }

    protected function getHeaderActions(): array
    {
        return [
            DisputeResource::respondAction(),
        ];
    }
}
