<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AdminBookkeeping;
use App\Filament\Pages\Analytics;
use App\Filament\Pages\ReportExport;
use App\Filament\Pages\SystemHealth;
use App\Filament\Pages\TransactionImport;
use App\Filament\Widgets\AnalyticsOverview;
use App\Filament\Widgets\RecentAuditLogs;
use App\Filament\Widgets\RecentFamilies;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\VoteOverview;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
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
            ->brandName('家族财务 · 平台运营端')
            ->colors([
                'primary' => Color::hex('#14532d'),
            ])
            ->authGuard('admin')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->pages([
                Dashboard::class,
                Analytics::class,
                AdminBookkeeping::class,
                ReportExport::class,
                SystemHealth::class,
                TransactionImport::class,
            ])
            ->widgets([
                StatsOverview::class,
                VoteOverview::class,
                AnalyticsOverview::class,
                RecentFamilies::class,
                RecentAuditLogs::class,
            ])
            ->middleware([
                \App\Http\Middleware\RestrictAdminIp::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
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
