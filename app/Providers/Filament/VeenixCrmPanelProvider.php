<?php

namespace App\Providers\Filament;

use App\Filament\Veenix\Pages\Today;
use App\Http\Middleware\VeenixCrmHost;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Veenix CRM — sales pipeline for the Veenix clinic software, at crm.veenix.in.
 * Same app, users and 2FA as the Towercircle admin, but its own domain, branding and screens
 * (app/Filament/Veenix). Only users allowed by User::canUseVeenixCrm() can sign in.
 */
class VeenixCrmPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('veenix')
            ->domain(config('app.veenix_crm_domain'))
            ->path('')
            ->login()
            ->passwordReset()
            ->profile()
            ->brandName('Veenix CRM')
            ->brandLogo(asset('img/veenix-crm-logo.svg'))
            ->darkModeBrandLogo(asset('img/veenix-crm-logo-dark.svg'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('img/veenix-favicon.svg'))
            ->colors([
                'primary' => Color::generateV3Palette('#184455'),
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ], isRequired: (bool) config('app.veenix_crm_2fa_required'))
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make('Sales'),
                NavigationGroup::make('Settings'),
            ])
            ->discoverResources(in: app_path('Filament/Veenix/Resources'), for: 'App\Filament\Veenix\Resources')
            ->discoverPages(in: app_path('Filament/Veenix/Pages'), for: 'App\Filament\Veenix\Pages')
            ->pages([Today::class])
            ->discoverWidgets(in: app_path('Filament/Veenix/Widgets'), for: 'App\Filament\Veenix\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                VeenixCrmHost::class.':panel',
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
