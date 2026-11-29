<?php

declare(strict_types=1);

namespace App\Filament\Workshop\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard as BaseDashboard;

final class Dashboard extends BaseDashboard
{
    public static function getNavigationLabel(): string
    {
        return __('Bosh sahifa');
    }

    public function getTitle(): string
    {
        $tenant = Filament::getTenant();

        return $tenant !== null ? (string) $tenant->getAttribute('name') : __('Bosh sahifa');
    }

    /**
     * @return array<string, ?int>
     */
    public function getColumns(): array
    {
        return ['default' => 1, 'md' => 2];
    }
}
