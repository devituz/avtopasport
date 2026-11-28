<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Resources\Members\Pages;

use App\Filament\Workshop\Resources\Members\MemberResource;
use Filament\Resources\Pages\ListRecords;

final class ListMembers extends ListRecords
{
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MemberResource::inviteAction(),
        ];
    }
}
