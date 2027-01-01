<?php

namespace App\Providers\Filament;

use App\Enums\NavigationGroup;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\RestrictCashierToPos;
use App\Http\Middleware\SetUserLocale;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup as FilamentNavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile()
            ->brandName(fn (): string => __('erp.app_name'))
            ->brandLogo(fn (): string => asset('images/meron-logo.png'))
            ->brandLogoHeight('2.25rem')
            ->font('IBM Plex Sans Arabic')
            ->sidebarCollapsibleOnDesktop()
            ->darkMode(true)
            ->colors([
                'primary' => Color::hex('#A31621'),
                'success' => Color::Emerald,
                'danger' => Color::Rose,
                'warning' => Color::Amber,
                'info' => Color::Sky,
            ])
            ->navigationGroups(array_map(
                static fn (NavigationGroup $group): FilamentNavigationGroup => FilamentNavigationGroup::make()
                    ->label(static fn (): string => $group->getLabel())
                    ->icon($group->getIcon()),
                NavigationGroup::cases(),
            ))
            ->navigationItems([
                NavigationItem::make('retail_pos')
                    ->label(static fn (): string => __('erp.nav_items.retail_pos'))
                    ->group(static fn (): string => NavigationGroup::Sales->getLabel())
                    ->icon('heroicon-o-calculator')
                    ->sort(1)
                    ->url(static fn (): string => route('erp.pos'), shouldOpenInNewTab: true)
                    ->visible(static fn (): bool => auth()->user()?->can('access_retail_pos') ?? false),
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn (): string => '<link rel="stylesheet" href="'.asset('css/erp-custom.css').'?v=11">',
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.language-switcher'),
            )
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                RestrictCashierToPos::class,
                SetUserLocale::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
