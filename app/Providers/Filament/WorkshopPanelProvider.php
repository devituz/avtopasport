<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Workshop\Pages\Auth\Login;
use App\Filament\Workshop\Pages\Dashboard;
use App\Filament\Workshop\Tenancy\EditWorkshopProfile;
use App\Filament\Workshop\Tenancy\RegisterWorkshop;
use App\Http\Middleware\SetLocale;
use App\Models\Workshop;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

final class WorkshopPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('workshop')
            ->path('workshop')
            ->login(Login::class)
            ->favicon(asset('icon.svg'))
            ->brandName(static fn (): string => 'AvtoTarix · '.__('Ustaxona'))
            ->colors([
                'primary' => Color::Emerald,
                'gray' => Color::Slate,
                'warning' => Color::Amber,
                'danger' => Color::Rose,
                'info' => Color::Sky,
                'success' => Color::Emerald,
            ])
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->font('Inter')
            ->spa()
            ->darkMode()
            ->sidebarCollapsibleOnDesktop()
            // Guruh sarlavhasi va strelka bir xil ishlasin: guruhlar doim ochiq (bo'limlar kam).
            ->collapsibleNavigationGroups(false)
            ->maxContentWidth(Width::SevenExtraLarge)
            ->globalSearch()
            ->databaseNotifications()
            ->databaseNotificationsPolling('30s')
            ->unsavedChangesAlerts()
            ->tenant(Workshop::class, slugAttribute: 'slug')
            ->tenantRegistration(RegisterWorkshop::class)
            // Ustaxona ichida turganda bu tugma "yana bitta ustaxona" degani — nomi shuni aniq aytsin.
            ->tenantMenuItems(['register' => static fn (Action $action): Action => $action->label(__('Yangi ustaxona qo‘shish'))])
            ->tenantProfile(EditWorkshopProfile::class)
            ->searchableTenantMenu()
            // FR-4.2/4.3: ustaxona holati (pending/suspended/blocked) har sahifada ko'rinsin.
            ->renderHook(PanelsRenderHook::CONTENT_START, static fn (): View => view('filament.workshop.status-banner'))
            // Mobil: 44px maydonlar, 16px shrift (iOS zoom'siz), PWA meta.
            ->renderHook(PanelsRenderHook::HEAD_END, static fn (): View => view('filament.partials.mobile-head', ['manifest' => '/manifest-workshop.webmanifest']))
            // Til almashtirgich: foydalanuvchi menyusida va kirish sahifasida.
            ->renderHook(PanelsRenderHook::USER_MENU_PROFILE_AFTER, static fn (): View => view('filament.partials.locale-switcher'))
            // Yangi ustaxona: login sahifasidan hisob yaratishga yo'l (keyin /workshop/new ga qaytadi).
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, static fn (): View => view('filament.workshop.register-link'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, static fn (): View => view('filament.partials.locale-switcher', ['compact' => true]))
            ->navigationGroups([
                NavigationGroup::make(static fn (): string => __('Ish'))->icon(null),
                NavigationGroup::make(static fn (): string => __('Ustaxona'))->icon(null),
            ])
            ->discoverResources(in: app_path('Filament/Workshop/Resources'), for: 'App\Filament\Workshop\Resources')
            ->discoverPages(in: app_path('Filament/Workshop/Pages'), for: 'App\Filament\Workshop\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Workshop/Widgets'), for: 'App\Filament\Workshop\Widgets')
            ->widgets([])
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
