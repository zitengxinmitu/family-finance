<?php

namespace App\Filament\Widgets;

use App\Modules\Admin\Services\AnalyticsService;
use App\Support\AdminPermissions;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AnalyticsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_ANALYTICS);
    }

    protected function getStats(): array
    {
        $metrics = AnalyticsService::keyMetrics(30);

        return [
            Stat::make('新增家庭（近 30 天）', number_format($metrics['new_families']))
                ->description('统计范围：近 30 天')
                ->descriptionIcon('heroicon-m-home-modern')
                ->color('primary'),
            Stat::make('活跃家庭（近 30 天）', number_format($metrics['active_families']))
                ->description('活跃率 '.$metrics['active_rate_label'].'（总家庭 '.$metrics['total_families'].'）')
                ->descriptionIcon('heroicon-m-bolt')
                ->color('success'),
            Stat::make(
                '失败任务（近 7 天）',
                $metrics['queue_available'] ? number_format($metrics['failed_recent']) : '—',
            )
                ->description($metrics['queue_available'] ? '来自 failed_jobs 队列' : '队列未启用或暂无数据')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($metrics['queue_available'] && $metrics['failed_recent'] > 0 ? 'danger' : 'gray'),
        ];
    }
}
