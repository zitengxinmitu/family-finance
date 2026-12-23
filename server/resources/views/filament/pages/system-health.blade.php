@php
    $health = $health ?? [];
    $cardStyle = 'border: 1px solid rgba(0,0,0,.08); border-radius: 12px; padding: 16px; background: #fff;';
    $gridStyle = 'display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px;';
    $kvStyle = 'display: grid; grid-template-columns: 140px 1fr; gap: 6px 12px; font-size: 13px;';
    $labelStyle = 'color: #6b7280;';
    $valueStyle = 'word-break: break-all;';
@endphp

<x-filament-panels::page>
    {{-- 顶部提示 --}}
    <div style="{{ $cardStyle }}">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 12px; align-items: center;">
            <div>
                <div style="font-size: 15px; font-weight: 600;">系统运行状态</div>
                <div style="font-size: 12px; color: #6b7280; margin-top: 4px;">
                    本页仅只读展示系统信息；失败任务的重试/删除操作会记录审计日志。
                </div>
            </div>
            <div style="font-size: 12px; color: #6b7280;">
                Git commit：<span style="font-family: monospace;">{{ $health['version']['git_commit'] ?? '未知' }}</span>
            </div>
        </div>
    </div>

    <div style="{{ $gridStyle }}">
        {{-- 应用信息 --}}
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">应用信息</div>
            <div style="{{ $kvStyle }}">
                <span style="{{ $labelStyle }}">PHP 版本</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['php_version'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">Laravel 版本</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['laravel_version'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">APP_ENV</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['app_env'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">APP_DEBUG</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['app_debug'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">时区</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['timezone'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">缓存驱动</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['cache_driver'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">队列驱动</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['queue_driver'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">会话驱动</span>
                <span style="{{ $valueStyle }}">{{ $health['app']['session_driver'] ?? '未知' }}</span>
            </div>
        </div>

        {{-- 数据库 --}}
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">数据库</div>
            <div style="{{ $kvStyle }}">
                <span style="{{ $labelStyle }}">连接名</span>
                <span style="{{ $valueStyle }}">{{ $health['database']['connection'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">驱动</span>
                <span style="{{ $valueStyle }}">{{ $health['database']['driver'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">数据库版本</span>
                <span style="{{ $valueStyle }}">{{ $health['database']['version'] ?? '未知' }}</span>
            </div>
            @if (! empty($health['database']['message']))
                <div style="font-size: 12px; color: #b45309; margin-top: 8px;">{{ $health['database']['message'] }}</div>
            @endif
        </div>

        {{-- 存储 --}}
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">存储</div>
            <div style="{{ $kvStyle }}">
                <span style="{{ $labelStyle }}">磁盘总计</span>
                <span style="{{ $valueStyle }}">{{ $health['storage']['total'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">磁盘剩余</span>
                <span style="{{ $valueStyle }}">{{ $health['storage']['free'] ?? '未知' }}</span>
                <span style="{{ $labelStyle }}">磁盘已用</span>
                <span style="{{ $valueStyle }}">{{ $health['storage']['used'] ?? '未知' }}</span>
            </div>
            @if (! empty($health['storage']['message']))
                <div style="font-size: 12px; color: #b45309; margin-top: 8px;">{{ $health['storage']['message'] }}</div>
            @endif
            <div style="margin-top: 10px; font-size: 13px;">
                @foreach ($health['storage']['checks'] ?? [] as $check)
                    <div style="display: flex; justify-content: space-between; gap: 8px; padding: 4px 0; border-top: 1px solid rgba(0,0,0,.06);">
                        <span>{{ $check['label'] }}（{{ $check['path'] }}）</span>
                        <span style="font-weight: 600; color: {{ $check['writable'] ? '#15803d' : '#b91c1c' }};">{{ $check['status'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- 备份 --}}
        <div style="{{ $cardStyle }}">
            <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">备份</div>
            <div style="{{ $kvStyle }}">
                <span style="{{ $labelStyle }}">备份状态</span>
                <span style="{{ $valueStyle }}; font-weight: 600; color: {{ ($health['backup']['configured'] ?? false) ? '#15803d' : '#b45309' }};">
                    {{ $health['backup']['status'] ?? '未配置' }}
                </span>
            </div>
            <div style="font-size: 12px; color: #6b7280; margin-top: 8px;">
                {{ $health['backup']['detail'] ?? '当前未配置备份方案，暂无备份状态可展示。' }}
            </div>
        </div>
    </div>

    {{-- 队列健康 --}}
    <div style="{{ $cardStyle }}">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; align-items: baseline; margin-bottom: 10px;">
            <div style="font-size: 15px; font-weight: 600;">队列</div>
            <div style="font-size: 13px; color: #6b7280;">
                待处理任务：{{ number_format($health['queue']['pending'] ?? 0) }}
                · 失败任务：{{ number_format($health['queue']['failed_count'] ?? 0) }}
            </div>
        </div>

        @if (! empty($health['queue']['jobs_message']))
            <div style="font-size: 12px; color: #b45309; margin-bottom: 6px;">{{ $health['queue']['jobs_message'] }}</div>
        @endif
        @if (! empty($health['queue']['failed_message']))
            <div style="font-size: 12px; color: #b45309; margin-bottom: 6px;">{{ $health['queue']['failed_message'] }}</div>
        @endif

        @if ($health['queue']['failed_available'] ?? false)
            @if (count($health['queue']['recent'] ?? []) > 0)
                <div style="font-size: 13px; font-weight: 600; margin: 8px 0 6px;">最近 10 条失败任务</div>
                <div style="overflow-x: auto;">
                    {{ $this->table }}
                </div>
            @else
                <div style="font-size: 13px; color: #6b7280; padding: 12px 0;">暂无失败任务。</div>
            @endif
        @else
            <div style="font-size: 13px; color: #6b7280; padding: 12px 0;">
                未检测到 failed_jobs 表，失败任务统计与列表已安全降级为空。
            </div>
        @endif
    </div>

    {{-- 定时任务 --}}
    <div style="{{ $cardStyle }}">
        <div style="font-size: 15px; font-weight: 600; margin-bottom: 10px;">定时任务</div>
        @if ($health['schedule']['ok'] ?? false)
            <pre style="margin: 0; padding: 10px; background: #f9fafb; border-radius: 8px; font-size: 12px; overflow-x: auto; white-space: pre-wrap;">{{ $health['schedule']['output'] ?? '' }}</pre>
        @else
            <div style="font-size: 13px; color: #b45309;">{{ $health['schedule']['message'] ?? '获取定时任务列表失败，请稍后重试' }}</div>
        @endif
    </div>

    {{-- 日志 --}}
    <div style="{{ $cardStyle }}">
        <div style="display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px; align-items: baseline; margin-bottom: 10px;">
            <div style="font-size: 15px; font-weight: 600;">日志</div>
            <div style="font-size: 12px; color: #6b7280;">仅支持在线查看最近 200 行，敏感信息已脱敏；不提供下载或删除。</div>
        </div>

        @if (empty($health['logs']['files']))
            <div style="font-size: 13px; color: #6b7280;">暂无日志文件。</div>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; font-size: 13px; border-collapse: collapse;">
                    <thead>
                    <tr style="text-align: left; color: #6b7280;">
                        <th style="padding: 6px;">文件名</th>
                        <th style="padding: 6px;">大小</th>
                        <th style="padding: 6px;">修改时间</th>
                        <th style="padding: 6px;">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($health['logs']['files'] as $file)
                        <tr style="border-top: 1px solid rgba(0,0,0,.06);">
                            <td style="padding: 6px; word-break: break-all;">{{ $file['name'] }}</td>
                            <td style="padding: 6px;">{{ $file['size_label'] }}</td>
                            <td style="padding: 6px; white-space: nowrap;">{{ $file['modified_at'] }}</td>
                            <td style="padding: 6px; white-space: nowrap;">
                                <a href="{{ \App\Filament\Pages\SystemHealth::getUrl(['log' => $file['name']]) }}"
                                   style="color: #14532d; font-weight: 600; text-decoration: underline;">
                                    查看最近 200 行
                                </a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if (! empty($health['logs']['message']))
            <div style="font-size: 13px; color: #b45309; margin-top: 8px;">{{ $health['logs']['message'] }}</div>
        @endif

        @if (! empty($health['logs']['selected']))
            <div style="margin-top: 12px;">
                <div style="font-size: 13px; font-weight: 600; margin-bottom: 6px;">
                    {{ $health['logs']['selected']['name'] }} · 最近 200 行（敏感信息已脱敏）
                </div>
                <pre style="margin: 0; padding: 10px; background: #111827; color: #e5e7eb; border-radius: 8px; font-size: 12px; overflow-x: auto; max-height: 480px; white-space: pre-wrap;">{{ implode("\n", $health['logs']['lines'] ?? []) }}</pre>
            </div>
        @endif
    </div>
</x-filament-panels::page>
