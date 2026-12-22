@extends('layouts.admin')

@section('title', '审计日志')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">审计日志</h1>
        <p class="page-desc">按家庭、操作人、动作与日期筛选，仅查看不修改。</p>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="filter-form">
        <div class="field">
            <label for="family_id">家庭 ID</label>
            <input id="family_id" type="number" name="family_id" min="1" value="{{ $filters['family_id'] ?? '' }}" placeholder="如 1">
        </div>
        <div class="field">
            <label for="user_id">操作人用户 ID</label>
            <input id="user_id" type="number" name="user_id" min="1" value="{{ $filters['user_id'] ?? '' }}" placeholder="如 1">
        </div>
        <div class="field">
            <label for="action">动作</label>
            <select id="action" name="action">
                <option value="">全部动作</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $action }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="date_from">开始日期</label>
            <input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
        </div>
        <div class="field">
            <label for="date_to">结束日期</label>
            <input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">筛选</button>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.audit-logs.index') }}">重置</a>
        </div>
    </form>
</div>

@if ($logs->isEmpty())
    <div class="card">
        <div class="empty">没有符合条件的审计日志。</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID</th>
                <th>时间</th>
                <th>家庭</th>
                <th>操作人</th>
                <th>动作</th>
                <th>对象</th>
                <th>IP</th>
                <th>变更内容</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($logs as $log)
                <tr>
                    <td>{{ $log->id }}</td>
                    <td>{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>
                        @if ($log->family)
                            <a href="{{ route('admin.families.show', ['family' => $log->family_id]) }}">{{ $log->family->name }}</a>
                        @elseif ($log->family_id !== null)
                            家庭 #{{ $log->family_id }}
                        @else
                            全员 / 平台
                        @endif
                    </td>
                    <td>
                        @if ($log->admin)
                            管理员：{{ $log->admin->name }}
                        @elseif ($log->user)
                            <a href="{{ route('admin.users.show', ['user' => $log->user_id]) }}">{{ $log->user->name }}</a>
                        @elseif ($log->user_id !== null)
                            用户 #{{ $log->user_id }}
                        @else
                            —
                        @endif
                    </td>
                    <td><code>{{ $log->action }}</code></td>
                    <td>{{ $log->target_type }}{{ $log->target_id !== null ? '#'.$log->target_id : '' }}</td>
                    <td>{{ $log->ip ?? '—' }}</td>
                    <td>
                        @if (! empty($log->changes))
                            <details class="edit-panel">
                                <summary>查看变更</summary>
                                <pre class="json">{{ json_encode($log->changes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                            </details>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {!! $logs->links('partials.pagination') !!}
@endif
@endsection
