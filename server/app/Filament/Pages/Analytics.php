<?php

namespace App\Filament\Pages;

use App\Modules\Admin\Services\AnalyticsService;
use App\Support\AdminPermissions;
use Filament\Pages\Page;

class Analytics extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = '运营看板';

    protected static ?string $title = '运营看板';

    protected static ?int $navigationSort = 3;

    protected static string $view = 'filament.pages.analytics';

    protected static ?string $slug = 'analytics';

    public int $days = 30;

    /**
     * @var array<string, mixed>
     */
    public array $report = [];

    public static function canAccess(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_ANALYTICS);
    }

    public function mount(): void
    {
        $days = (int) request()->query('days', 30);
        $this->days = AnalyticsService::normalizeDays($days);
        $this->report = AnalyticsService::dashboard($this->days);
    }
}
