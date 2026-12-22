<?php

namespace App\Modules\Admin\Services;

use App\Modules\Budget\Models\Budget;
use App\Modules\Family\Models\Family;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Notification\Models\AnnouncementRead;
use App\Modules\Notification\Models\UserMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AnalyticsService
{
    public const RANGES = [7, 30, 90];

    public static function normalizeDays(int $days): int
    {
        return in_array($days, self::RANGES, true) ? $days : 30;
    }

    /**
     * 运营看板完整统计数据。
     *
     * @return array<string, mixed>
     */
    public static function dashboard(int $days = 30): array
    {
        $days = self::normalizeDays($days);
        $end = now()->endOfDay();
        $start = now()->subDays($days - 1)->startOfDay();
        $granularity = $days > 30 ? 'week' : 'day';

        $userTrend = self::createdTrend('users', $start, $end, $granularity);
        $familyTrend = self::createdTrend('families', $start, $end, $granularity);

        $activeFamiliesCount = count(self::activeFamilyIdsBetween($start, $end));
        $totalFamilies = Family::query()->count();
        $activeRate = $totalFamilies > 0
            ? round($activeFamiliesCount / $totalFamilies * 100, 1)
            : 0.0;

        $transactionsCount = Transaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->count();
        $budgetFamiliesCount = Budget::query()
            ->whereBetween('created_at', [$start, $end])
            ->distinct()
            ->count('family_id');
        $announcementReads = AnnouncementRead::query()
            ->whereBetween('read_at', [$start, $end])
            ->count();
        $messageReads = UserMessage::query()
            ->whereNotNull('read_at')
            ->whereBetween('read_at', [$start, $end])
            ->count();

        return [
            'days' => $days,
            'start' => $start->toDateTimeString(),
            'end' => $end->toDateTimeString(),
            'granularity' => $granularity,
            'granularity_label' => $granularity === 'week' ? '按周聚合' : '按天聚合',
            'new_users' => [
                'total' => $userTrend['total'],
                'trend' => $userTrend['buckets'],
            ],
            'new_families' => [
                'total' => $familyTrend['total'],
                'trend' => $familyTrend['buckets'],
            ],
            'active_families' => [
                'count' => $activeFamiliesCount,
                'total_families' => $totalFamilies,
                'rate' => $activeRate,
                'rate_label' => self::percent($activeRate),
            ],
            'retention' => self::monthlyRetention(6),
            'feature_usage' => [
                'transactions' => $transactionsCount,
                'budget_families' => $budgetFamiliesCount,
                'announcement_reads' => $announcementReads,
                'message_reads' => $messageReads,
            ],
            'queue' => self::queueHealth($start, $end, $granularity),
        ];
    }

    /**
     * 仪表盘关键卡片使用的轻量指标。
     *
     * @return array<string, mixed>
     */
    public static function keyMetrics(int $days = 30): array
    {
        $days = self::normalizeDays($days);
        $end = now()->endOfDay();
        $start = now()->subDays($days - 1)->startOfDay();

        $newFamilies = Family::query()
            ->whereBetween('created_at', [$start, $end])
            ->count();
        $activeFamilies = count(self::activeFamilyIdsBetween($start, $end));
        $totalFamilies = Family::query()->count();
        $activeRate = $totalFamilies > 0
            ? round($activeFamilies / $totalFamilies * 100, 1)
            : 0.0;

        $queueAvailable = Schema::hasTable('failed_jobs');
        $failedRecent = 0;

        if ($queueAvailable) {
            $failedRecent = (int) DB::table('failed_jobs')
                ->where('failed_at', '>=', now()->subDays(7))
                ->count();
        }

        return [
            'days' => $days,
            'new_families' => $newFamilies,
            'active_families' => $activeFamilies,
            'total_families' => $totalFamilies,
            'active_rate' => $activeRate,
            'active_rate_label' => self::percent($activeRate),
            'queue_available' => $queueAvailable,
            'failed_recent' => $failedRecent,
        ];
    }

    /**
     * 最近 N 个月记账留存：每月活跃家庭与上月活跃家庭交集占比。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function monthlyRetention(int $months = 6): array
    {
        $currentMonth = now()->startOfMonth();
        $firstMonth = $currentMonth->copy()->subMonths($months - 1);

        $previousIds = self::activeFamilyIdsBetween(
            $firstMonth->copy()->subMonth()->startOfMonth(),
            $firstMonth->copy()->subMonth()->endOfMonth(),
        );

        $rows = [];

        for ($i = 0; $i < $months; $i++) {
            $monthStart = $firstMonth->copy()->addMonths($i)->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();

            $ids = self::activeFamilyIdsBetween($monthStart, $monthEnd);
            $previousCount = count($previousIds);
            $retainedCount = count(array_intersect($ids, $previousIds));
            $rate = $previousCount > 0
                ? round($retainedCount / $previousCount * 100, 1)
                : null;

            $rows[] = [
                'month' => $monthStart->format('Y-m'),
                'active_count' => count($ids),
                'previous_active_count' => $previousCount,
                'retained_count' => $retainedCount,
                'retention_rate' => $rate,
                'retention_label' => $rate === null ? '—' : self::percent($rate),
            ];

            $previousIds = $ids;
        }

        return $rows;
    }

    /**
     * 队列健康：failed_jobs 按天/周计数、最近 7 天失败数与最近失败记录。
     * 未创建 failed_jobs 表时安全降级为全 0 / 空列表。
     *
     * @return array<string, mixed>
     */
    public static function queueHealth(Carbon $start, Carbon $end, string $granularity = 'day'): array
    {
        $buckets = self::emptyBuckets($start, $end, $granularity);

        if (! Schema::hasTable('failed_jobs')) {
            return [
                'available' => false,
                'granularity' => $granularity,
                'buckets' => $buckets,
                'total' => 0,
                'recent_count' => 0,
                'latest' => [],
            ];
        }

        $daily = DB::table('failed_jobs')
            ->whereNotNull('failed_at')
            ->whereBetween('failed_at', [$start, $end])
            ->selectRaw('DATE(failed_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(failed_at)')
            ->pluck('total', 'day')
            ->all();

        $buckets = self::fillBuckets($buckets, $daily, $start, $granularity);

        $total = array_sum(array_column($buckets, 'value'));
        $recentCount = (int) DB::table('failed_jobs')
            ->where('failed_at', '>=', now()->subDays(7))
            ->count();

        $latest = DB::table('failed_jobs')
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get(['uuid', 'connection', 'queue', 'failed_at', 'exception'])
            ->map(function ($row): array {
                $firstLine = trim(strtok((string) $row->exception, "\n") ?: '');

                return [
                    'uuid' => (string) ($row->uuid ?? ''),
                    'connection' => (string) ($row->connection ?? ''),
                    'queue' => (string) ($row->queue ?? ''),
                    'failed_at' => (string) ($row->failed_at ?? ''),
                    'exception_summary' => mb_substr($firstLine, 0, 160),
                ];
            })
            ->all();

        return [
            'available' => true,
            'granularity' => $granularity,
            'buckets' => $buckets,
            'total' => $total,
            'recent_count' => $recentCount,
            'latest' => $latest,
        ];
    }

    public static function percent(?float $rate): string
    {
        if ($rate === null) {
            return '—';
        }

        $formatted = rtrim(rtrim(number_format($rate, 1, '.', ''), '0'), '.');

        return $formatted.'%';
    }

    /**
     * 指定期间内有流水（未软删）的不同家庭 ID。
     *
     * @return array<int, int>
     */
    private static function activeFamilyIdsBetween(Carbon $start, Carbon $end): array
    {
        return Transaction::query()
            ->whereBetween('occurred_at', [$start, $end])
            ->distinct()
            ->pluck('family_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * 按 created_at 聚合新增数量（兼容 MySQL 5.7 与 SQLite，不使用窗口函数/CTE）。
     *
     * @return array{granularity: string, buckets: array<int, array<string, mixed>>, total: int}
     */
    private static function createdTrend(string $table, Carbon $start, Carbon $end, string $granularity): array
    {
        $daily = DB::table($table)
            ->whereBetween('created_at', [$start, $end])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupByRaw('DATE(created_at)')
            ->pluck('total', 'day')
            ->all();

        $buckets = self::fillBuckets(
            self::emptyBuckets($start, $end, $granularity),
            $daily,
            $start,
            $granularity,
        );

        return [
            'granularity' => $granularity,
            'buckets' => $buckets,
            'total' => array_sum(array_column($buckets, 'value')),
        ];
    }

    /**
     * @return array<int, array{start: string, end: string, label: string, value: int}>
     */
    private static function emptyBuckets(Carbon $start, Carbon $end, string $granularity): array
    {
        $buckets = [];
        $cursor = $start->copy()->startOfDay();
        $rangeEnd = $end->copy()->endOfDay();

        while ($cursor->lte($rangeEnd)) {
            $bucketEnd = $granularity === 'week'
                ? $cursor->copy()->addDays(6)->endOfDay()
                : $cursor->copy()->endOfDay();

            if ($bucketEnd->gt($rangeEnd)) {
                $bucketEnd = $rangeEnd->copy();
            }

            $buckets[] = [
                'start' => $cursor->format('Y-m-d'),
                'end' => $bucketEnd->format('Y-m-d'),
                'label' => $cursor->format('m-d'),
                'value' => 0,
            ];

            $cursor = $granularity === 'week'
                ? $cursor->copy()->addDays(7)->startOfDay()
                : $cursor->copy()->addDay()->startOfDay();
        }

        return $buckets;
    }

    /**
     * 将按天聚合结果填充到日/周桶中，缺失日期保持 0。
     *
     * @param  array<int, array{start: string, end: string, label: string, value: int}>  $buckets
     * @param  array<string, int|string>  $daily
     * @return array<int, array{start: string, end: string, label: string, value: int}>
     */
    private static function fillBuckets(array $buckets, array $daily, Carbon $start, string $granularity): array
    {
        $rangeStart = $start->copy()->startOfDay();
        $size = $granularity === 'week' ? 7 : 1;

        foreach ($daily as $day => $total) {
            $offset = (int) $rangeStart->diffInDays(Carbon::parse((string) $day)->startOfDay(), false);

            if ($offset < 0) {
                continue;
            }

            $index = intdiv($offset, $size);

            if (isset($buckets[$index])) {
                $buckets[$index]['value'] += (int) $total;
            }
        }

        return $buckets;
    }
}
