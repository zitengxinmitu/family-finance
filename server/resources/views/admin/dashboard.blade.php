@extends('layouts.admin')

@section('title', '看板')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">运营看板</h1>
        <p class="page-desc">统计周期：{{ $stats['period'] }} · 运营端不直接修改账目，可维护系统公告。</p>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="{{ route('admin.families.index') }}">家庭列表</a>
        <a class="btn btn-outline" href="{{ route('admin.users.index') }}">用户列表</a>
        <a class="btn btn-outline" href="{{ route('admin.announcements.index') }}">系统公告</a>
        <a class="btn btn-outline" href="{{ route('admin.audit-logs.index') }}">审计日志</a>
    </div>
</div>

<div class="grid grid-3">
    <div class="stat-card">
        <div class="stat-label">用户数</div>
        <div class="stat-value">{{ number_format($stats['users_count']) }}</div>
        <div class="stat-sub">全部注册用户</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">家庭数</div>
        <div class="stat-value">{{ number_format($stats['families_count']) }}</div>
        <div class="stat-sub">全部家庭</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">流水数</div>
        <div class="stat-value">{{ number_format($stats['transactions_count']) }}</div>
        <div class="stat-sub">未删除流水</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">本月收入</div>
        <div class="stat-value">{{ \App\Support\Money::format($stats['income_cents']) }}</div>
        <div class="stat-sub">{{ $stats['period'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">本月支出</div>
        <div class="stat-value">{{ \App\Support\Money::format($stats['expense_cents']) }}</div>
        <div class="stat-sub">支出减退款</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">本月结余</div>
        <div class="stat-value">{{ \App\Support\Money::format($stats['balance_cents']) }}</div>
        <div class="stat-sub">收入 - 支出</div>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <div class="card-header">
            <h2>最近创建的家庭</h2>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.families.index') }}">查看全部</a>
        </div>
        @if ($recentFamilies->isEmpty())
            <div class="empty">暂无家庭数据。</div>
        @else
            <div class="table-wrap">
                <table class="table" style="min-width: 0;">
                    <thead>
                    <tr>
                        <th>家庭</th>
                        <th>创建者</th>
                        <th>成员数</th>
                        <th>创建时间</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($recentFamilies as $family)
                        <tr>
                            <td><a href="{{ route('admin.families.show', ['family' => $family->id]) }}">{{ $family->name }}</a></td>
                            <td>{{ $family->owner?->name ?? '—' }}</td>
                            <td>{{ $family->members_count }}</td>
                            <td>{{ $family->created_at?->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-header">
            <h2>最近审计日志</h2>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.audit-logs.index') }}">查看全部</a>
        </div>
        @if ($recentLogs->isEmpty())
            <div class="empty">暂无审计日志。</div>
        @else
            <div class="table-wrap">
                <table class="table" style="min-width: 0;">
                    <thead>
                    <tr>
                        <th>时间</th>
                        <th>家庭</th>
                        <th>操作人</th>
                        <th>动作</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($recentLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->format('Y-m-d H:i') }}</td>
                            <td>{{ $log->family?->name ?? ($log->family_id !== null ? '家庭 #'.$log->family_id : '全员 / 平台') }}</td>
                            <td>{{ $log->admin?->name ? '管理员：'.$log->admin->name : ($log->user?->name ?? ($log->user_id !== null ? '用户 #'.$log->user_id : '—')) }}</td>
                            <td><code>{{ $log->action }}</code></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
