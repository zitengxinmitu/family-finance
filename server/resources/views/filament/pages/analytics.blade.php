<x-filament-panels::page>
    @php
        $report = $report ?? [];
        $days = (int) ($report['days'] ?? 30);
        $ranges = \App\Modules\Admin\Services\AnalyticsService::RANGES;
        $cardStyle = 'border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 16px; background: #fff;';
        $gridStyle = 'display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px;';
        $barColor = '#14532d';
    @endphp

    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">
        <div>
            <div style="font-size: 14px; color: #6b7280;">
                统计周期：{{ $report['start'] ?? '—' }} 至 {{ $report['end'] ?? '—' }} · {{ $report['granularity_label'] ?? '' }}
            </div>
        </div>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            @foreach ($ranges as $range)
                @php $active = $days === $range; @endphp
                <a href="{{ \App\Filament\Pages\Analytics::getUrl(['days' => $range]) }}"
                   style="padding: 6px 14px; border-radius: 8px; font-size: 14px; text-decoration: none; border: 1px solid {{ $active ? '#14532d' : 'rgba(0,0,0,.15)' }}; background: {{ $active ? '#14532d' : '#fff' }}; color: {{ $active ? '#fff' : '#111827' }};">
                    近 {{ $range }} 天
                </a>
            @endforeach
        </div>
    </div>

    {{-- 关键指标 --}}
    <div style="{{ $gridStyle }}">
        <div style="{{ $cardStyle }}">
            <div style="font-size: 13px; color: #6b7280;">新增用户</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 4px;">{{ number_format($report['new_users']['total'] ?? 0) }}</div>
            <div style="font-size: 12px; color: #6b7280;">近 {{ $days }} 天注册</div>
        </div>
        <div style="{{ $cardStyle }}">
            <div style="font-size: 13px; color: #6b7280;">新增家庭</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 4px;">{{ number_format($report['new_families']['total'] ?? 0) }}</div>
            <div style="font-size: 12px; color: #6b7280;">近 {{ $days }} 天创建</div>
        </div>
        <div style="{{ $cardStyle }}">
            <div style="font-size: 13px; color: #6b7280;">活跃家庭</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 4px;">{{ number_format($report['active_families']['count'] ?? 0) }}</div>
            <div style="font-size: 12px; color: #6b7280;">
                活跃率 {{ $report['active_families']['rate_label'] ?? '0%' }}（总家庭 {{ number_format($report['active_families']['total_families'] ?? 0) }}）
            </div>
        </div>
        <div style="{{ $cardStyle }}">
            <div style="font-size: 13px; color: #6b7280;">流水数</div>
            <div style="font-size: 28px; font-weight: 700; margin-top: 4px;">{{ number_format($report['feature_usage']['transactions'] ?? 0) }}</div>
            <div style="font-size: 12px; color: #6b7280;">周期内有流水记录</div>
        </div>
    </div>

    {{-- 趋势图 --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px;">
        @foreach ([
            ['title' => '新增用户趋势', 'data' => $report['new_users'] ?? ['total' => 0, 'trend' => []]],
            ['title' => '新增家庭趋势', 'data' => $report['new_families'] ?? ['total' => 0, 'trend' => []]],
        ] as $chart)
            @php
                $trend = $chart['data']['trend'] ?? [];
                $maxValue = max(1, count($trend) > 0 ? max(array_column($trend, 'value')) : 1);
            @endphp
            <div style="{{ $cardStyle }}">
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px;">
                    <div style="font-size: 15px; font-weight: 600;">{{ $chart['title'] }}</div>
                    <div style="font-size: 13px; color: #6b7280;">
                        合计 {{ number_format($chart['data']['total'] ?? 0) }} · {{ $report['granularity_label'] ?? '' }}
                    </div>
                </div>
                @if (empty($trend))
                    <div style="font-size: 13px; color: #6b7280; padding: 40px 0; text-align: center;">暂无数据</div>
                @else
                    <div style="display: flex; align-items: flex-end; gap: {{ count($trend) > 31 ? '2px' : '4px' }}; height: 160px; border-bottom: 1px solid rgba(0,0,0,.1); padding-bottom: 2px;">
                        @foreach ($trend as $bucket)
                            @php $height = $bucket['value'] > 0 ? max(4, (int) round($bucket['value'] / $maxValue * 100)) : 0; @endphp
                            <div style="flex: 1; min-width: 2px; height: 100%; display: flex; align-items: flex-end;"
                                 title="{{ $bucket['start'] }} {{ $bucket['start'] !== $bucket['end'] ? '~ '.$bucket['end'] : '' }}：{{ $bucket['value'] }}">
                                <div style="width: 100%; height: {{ $height }}%; background: {{ $barColor }}; border-radius: 3px 3px 0 0;"></div>
                            </div>
                        @endforeach
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 11px; color: #6b7280; margin-top: 4px;">
                        <span>{{ $trend[0]['start'] }}</span>
                        <span>峰值 {{ $maxValue }} / 桶</span>
                        <span>{{ $trend[count($trend) - 1]['end'] }}</span>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- 功能使用与队列健康 --}}
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px;">
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">功能使用（近 {{ $days }} 天）</div>
            <div style="{{ $gridStyle }}">
                <div>
                    <div style="font-size: 12px; color: #6b7280;">流水数</div>
                    <div style="font-size: 22px; font-weight: 700;">{{ number_format($report['feature_usage']['transactions'] ?? 0) }}</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #6b7280;">预算设置家庭数</div>
                    <div style="font-size: 22px; font-weight: 700;">{{ number_format($report['feature_usage']['budget_families'] ?? 0) }}</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #6b7280;">公告已读数</div>
                    <div style="font-size: 22px; font-weight: 700;">{{ number_format($report['feature_usage']['announcement_reads'] ?? 0) }}</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #6b7280;">消息已读数</div>
                    <div style="font-size: 22px; font-weight: 700;">{{ number_format($report['feature_usage']['message_reads'] ?? 0) }}</div>
                </div>
            </div>
        </div>

        <div style="{{ $cardStyle }}">
            <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 10px;">
                <div style="font-size: 15px; font-weight: 600;">队列健康</div>
                <div style="font-size: 12px; color: #6b7280;">
                    最近 7 天失败：{{ ($report['queue']['available'] ?? false) ? number_format($report['queue']['recent_count'] ?? 0) : '—' }}
                </div>
            </div>

            @if (! ($report['queue']['available'] ?? false))
                <div style="font-size: 13px; color: #6b7280; margin-bottom: 8px;">
                    未检测到 failed_jobs 队列表，已安全降级为 0，不影响其他指标。
                </div>
            @else
                <div style="font-size: 13px; color: #6b7280; margin-bottom: 8px;">
                    周期内失败总数：{{ number_format($report['queue']['total'] ?? 0) }}（{{ $report['granularity_label'] ?? '' }}）
                </div>
            @endif

            @php
                $queueTrend = $report['queue']['buckets'] ?? [];
                $queueMax = max(1, count($queueTrend) > 0 ? max(array_column($queueTrend, 'value')) : 1);
            @endphp
            <div style="display: flex; align-items: flex-end; gap: {{ count($queueTrend) > 31 ? '2px' : '4px' }}; height: 80px; border-bottom: 1px solid rgba(0,0,0,.1);">
                @forelse ($queueTrend as $bucket)
                    @php $height = $bucket['value'] > 0 ? max(4, (int) round($bucket['value'] / $queueMax * 100)) : 0; @endphp
                    <div style="flex: 1; min-width: 2px; height: 100%; display: flex; align-items: flex-end;"
                         title="{{ $bucket['start'] }}：{{ $bucket['value'] }}">
                        <div style="width: 100%; height: {{ $height }}%; background: #b91c1c; border-radius: 3px 3px 0 0;"></div>
                    </div>
                @empty
                    <div style="font-size: 13px; color: #6b7280; width: 100%; text-align: center; padding: 24px 0;">暂无失败任务</div>
                @endforelse
            </div>

            @if (! empty($report['queue']['latest']))
                <div style="margin-top: 10px; overflow-x: auto;">
                    <table style="width: 100%; font-size: 12px; border-collapse: collapse;">
                        <thead>
                        <tr style="text-align: left; color: #6b7280;">
                            <th style="padding: 4px 6px;">失败时间</th>
                            <th style="padding: 4px 6px;">队列</th>
                            <th style="padding: 4px 6px;">异常摘要</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($report['queue']['latest'] as $job)
                            <tr style="border-top: 1px solid rgba(0,0,0,.06);">
                                <td style="padding: 4px 6px; white-space: nowrap;">{{ $job['failed_at'] ?: '—' }}</td>
                                <td style="padding: 4px 6px; white-space: nowrap;">{{ $job['queue'] ?: '—' }}</td>
                                <td style="padding: 4px 6px;">{{ $job['exception_summary'] ?: '—' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- 记账留存 --}}
    <div style="{{ $cardStyle }}">
        <div style="display: flex; justify-content: space-between; align-items: baseline; margin-bottom: 8px; flex-wrap: wrap; gap: 8px;">
            <div style="font-size: 15px; font-weight: 600;">记账留存（最近 6 个月）</div>
            <div style="font-size: 12px; color: #6b7280;">留存率 = 本月活跃家庭与上月活跃家庭的交集 / 上月活跃家庭</div>
        </div>
        <div style="overflow-x: auto;">
            <table style="width: 100%; font-size: 13px; border-collapse: collapse;">
                <thead>
                <tr style="text-align: left; color: #6b7280;">
                    <th style="padding: 6px;">月份</th>
                    <th style="padding: 6px;">活跃家庭</th>
                    <th style="padding: 6px;">上月活跃家庭</th>
                    <th style="padding: 6px;">留存家庭</th>
                    <th style="padding: 6px;">留存率</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($report['retention'] ?? [] as $row)
                    <tr style="border-top: 1px solid rgba(0,0,0,.06);">
                        <td style="padding: 6px;">{{ $row['month'] }}</td>
                        <td style="padding: 6px;">{{ number_format($row['active_count']) }}</td>
                        <td style="padding: 6px;">{{ number_format($row['previous_active_count']) }}</td>
                        <td style="padding: 6px;">{{ number_format($row['retained_count']) }}</td>
                        <td style="padding: 6px; font-weight: 600;">{{ $row['retention_label'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="padding: 16px; text-align: center; color: #6b7280;">暂无留存数据</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
