<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\WorkshopPanelProvider;
use App\Providers\TranslationServiceProvider;

return [
    AppServiceProvider::class,
    TranslationServiceProvider::class,
    AdminPanelProvider::class,
    WorkshopPanelProvider::class,
];
