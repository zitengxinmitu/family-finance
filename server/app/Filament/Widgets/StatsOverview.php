<?php

namespace App\Filament\Widgets;

use App\Modules\Admin\Services\AdminStatsService;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $stats = AdminStatsService::dashboard();

        return [
            Stat::make('用户数', number_format($stats['users_count']))
                ->description('全部注册用户')
                ->descriptionIcon('heroicon-m-users')
                ->color('primary'),
            Stat::make('家庭数', number_format($stats['families_count']))
                ->description('全部家庭')
                ->descriptionIcon('heroicon-m-home')
                ->color('primary'),
            Stat::make('流水数', number_format($stats['transactions_count']))
                ->description('全部流水记录')
                ->descriptionIcon('heroicon-m-receipt-refund')
                ->color('primary'),
            Stat::make('本月收入', Money::format($stats['income_cents']))
                ->description('统计周期：'.$stats['period'])
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->color('success'),
            Stat::make('本月支出', Money::format($stats['expense_cents']))
                ->description('统计周期：'.$stats['period'])
                ->descriptionIcon('heroicon-m-arrow-trending-down')
                ->color('danger'),
            Stat::make('本月结余', Money::format($stats['balance_cents']))
                ->description('收入 - 支出')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($stats['balance_cents'] >= 0 ? 'success' : 'danger'),
        ];
    }
}
