<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\VoteResource;
use App\Modules\Vote\Models\Vote;
use App\Support\AdminPermissions;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\HtmlString;

class VoteOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = '家庭投票';

    public static function canView(): bool
    {
        return AdminPermissions::can(AdminPermissions::VIEW_VOTES);
    }

    protected function getStats(): array
    {
        $open = Vote::query()
            ->whereNull('closed_at')
            ->where(function ($builder): void {
                $builder->whereNull('ends_at')
                    ->orWhere('ends_at', '>', now());
            })
            ->count();
        $total = Vote::query()->count();
        $closed = $total - $open;

        return [
            Stat::make('进行中投票数', number_format($open))
                ->description('未结束且未过期')
                ->descriptionIcon('heroicon-m-play')
                ->color('success'),
            Stat::make('已结束投票数', number_format($closed))
                ->description('含手动结束与已过期')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('gray'),
            Stat::make('累计投票数', number_format($total))
                ->description(new HtmlString(
                    '<a href="'.e(VoteResource::getUrl('index')).'" style="text-decoration: underline;">查看全部投票</a>'
                ))
                ->descriptionIcon('heroicon-m-arrow-right')
                ->color('primary'),
        ];
    }
}
