<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Admin\Auth\Login;
use App\Filament\Support\InitialsAvatarProvider;
use App\Http\Middleware\SetLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->favicon(asset('icon.svg'))
            ->brandName('AvtoPasport')
            ->colors([
                'primary' => Color::Indigo,
                'gray' => Color::Slate,
            ])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->font('Inter')
            ->darkMode()
            ->spa()
            ->sidebarCollapsibleOnDesktop()
            // Guruh sarlavhasi va strelka bir xil ishlasin: guruhlar doim ochiq (bo'limlar kam).
            ->collapsibleNavigationGroups(false)
            ->maxContentWidth(Width::SevenExtraLarge)
            ->globalSearch()
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->unsavedChangesAlerts()
            // Mobil: 44px maydonlar, 16px shrift (iOS zoom'siz), PWA meta.
            ->renderHook(PanelsRenderHook::HEAD_END, static fn (): View => view('filament.partials.mobile-head'))
            // Til almashtirgich: foydalanuvchi menyusida va kirish sahifasida.
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, static fn (): View => view('filament.partials.locale-switcher'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, static fn (): View => view('filament.partials.locale-switcher', ['compact' => true]))
            ->navigationGroups([
                NavigationGroup::make(static fn (): string => __('Moderatsiya')),
                NavigationGroup::make(static fn (): string => __('Reyestr')),
                NavigationGroup::make(static fn (): string => __('Tizim')),
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                // Til: ?lang → users.locale → cookie → Accept-Language → uz. Session (va kirgan user) tayyor bo'lgach.
                SetLocale::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
