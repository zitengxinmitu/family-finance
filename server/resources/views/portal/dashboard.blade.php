@extends('layouts.portal')

@section('title', $family ? $family->name.' · 看板' : '开始使用')

@section('content')
@if (! $family)
    <div class="page-head">
        <div>
            <h1 class="page-title">开始使用家族财务</h1>
            <p class="page-desc">你还没有加入任何家庭。可以创建一个新家庭，或凭邀请码加入已有家庭。</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>最新公告</h2>
            <a class="btn btn-sm btn-outline" href="{{ route('portal.announcements.index') }}">全部公告</a>
        </div>
        @if (empty($announcements) || $announcements->isEmpty())
            <div class="empty">暂无公告。</div>
        @else
            <div class="announcement-list">
                @foreach ($announcements as $announcement)
                    <a class="announcement-item" href="{{ route('portal.announcements.show', ['announcement' => $announcement->id]) }}">
                        <div class="announcement-item-main">
                            <div class="announcement-item-head">
                                <strong>{{ $announcement->title }}</strong>
                                <span class="tag tag-strong">全员</span>
                            </div>
                            <div class="muted small">{{ \App\Modules\Notification\Services\AnnouncementService::excerpt($announcement->content, 70) }}</div>
                        </div>
                        <span class="muted small announcement-item-date">{{ $announcement->published_at?->format('Y-m-d') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="two-col">
        <div class="card">
            <h2 class="section-title">创建家庭</h2>
            <form method="POST" action="{{ route('portal.families.store') }}">
                @csrf
                <div class="field">
                    <label for="family-name">家庭名称</label>
                    <input id="family-name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="例如：张家">
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">创建家庭</button>
                </div>
            </form>
        </div>

        <div class="card">
            <h2 class="section-title">凭邀请码加入</h2>
            <form method="POST" action="{{ route('portal.families.join') }}">
                @csrf
                <div class="field">
                    <label for="invite-code">邀请码</label>
                    <input id="invite-code" type="text" name="invite_code" value="{{ old('invite_code') }}" required maxlength="32" placeholder="请输入 8 位邀请码">
                    <span class="hint">向家庭管理员索取邀请码，邀请码一次性使用且有有效期。</span>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">加入家庭</button>
                </div>
            </form>
        </div>
    </div>
@else
    @php
        $totalBalance = array_sum(array_column($accounts, 'current_balance_cents'));
    @endphp

    <div class="page-head">
        <div>
            <h1 class="page-title">{{ $family->name }} · 看板</h1>
            <p class="page-desc">统计周期：{{ $period }} · 我的角色：{{ \App\Support\Labels::role($role) }}</p>
        </div>
        <div class="actions">
            <a class="btn btn-outline" href="{{ route('portal.reports.monthly', ['family' => $family, 'period' => $period]) }}">查看月度报表</a>
            @can('create', [\App\Modules\Ledger\Models\Transaction::class, $family])
                <a class="btn btn-primary" href="{{ route('portal.transactions.create', ['family' => $family]) }}">新增流水</a>
            @endcan
        </div>
    </div>

    <div class="grid grid-4">
        <div class="stat-card">
            <div class="stat-label">本月收入</div>
            <div class="stat-value">{{ \App\Support\Money::format($report['income_cents']) }}</div>
            <div class="stat-sub">{{ $period }}</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">本月支出</div>
            <div class="stat-value">{{ \App\Support\Money::format($report['expense_cents']) }}</div>
            <div class="stat-sub">含退款冲减</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">本月结余</div>
            <div class="stat-value">{{ \App\Support\Money::format($report['balance_cents']) }}</div>
            <div class="stat-sub">收入 - 支出</div>
        </div>
        <div class="stat-card">
            <div class="stat-label">账户总余额</div>
            <div class="stat-value">{{ \App\Support\Money::format($totalBalance) }}</div>
            <div class="stat-sub">{{ count($accounts) }} 个在用账户</div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>最新公告</h2>
            <a class="btn btn-sm btn-outline" href="{{ route('portal.announcements.index') }}">全部公告</a>
        </div>
        @if (empty($announcements) || $announcements->isEmpty())
            <div class="empty">暂无公告。</div>
        @else
            <div class="announcement-list">
                @foreach ($announcements as $announcement)
                    <a class="announcement-item" href="{{ route('portal.announcements.show', ['announcement' => $announcement->id]) }}">
                        <div class="announcement-item-main">
                            <div class="announcement-item-head">
                                <strong>{{ $announcement->title }}</strong>
                                <span class="tag {{ $announcement->family_id === null ? 'tag-strong' : '' }}">
                                    {{ $announcement->family_id === null ? '全员' : ($announcement->family?->name ?? '家庭公告') }}
                                </span>
                            </div>
                            <div class="muted small">{{ \App\Modules\Notification\Services\AnnouncementService::excerpt($announcement->content, 70) }}</div>
                        </div>
                        <span class="muted small announcement-item-date">{{ $announcement->published_at?->format('Y-m-d') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="two-col">
        <div class="card">
            <div class="card-header">
                <h2>本月预算使用</h2>
                <a class="btn btn-sm btn-outline" href="{{ route('portal.budgets.index', ['family' => $family, 'period' => $period]) }}">预算管理</a>
            </div>
            @if (empty($budgets))
                <div class="empty">本周期尚未设置预算，<a href="{{ route('portal.budgets.index', ['family' => $family, 'period' => $period]) }}">去设置预算</a></div>
            @else
                @foreach ($budgets as $budget)
                    @php
                        $usage = $budget['usage'];
                        $percent = $usage === null ? 0 : min(100, (int) round($usage * 100));
                    @endphp
                    <div class="budget-row">
                        <div class="budget-row-head">
                            <strong>{{ $budget['scope'] === 'total' ? '总预算' : ($budget['category_name'] ?? '分类预算') }}</strong>
                            <span class="num">{{ \App\Support\Money::format($budget['used_cents']) }} / {{ \App\Support\Money::format($budget['amount_cents']) }}</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar {{ $budget['exceeded'] ? 'over' : '' }}" style="width: {{ $percent }}%;"></div>
                        </div>
                        <div class="budget-row-meta">
                            @if ($budget['exceeded'])
                                <span class="tag tag-strong">已超支 {{ \App\Support\Money::format(abs($budget['remaining_cents'])) }}</span>
                            @elseif ($usage !== null)
                                已使用 {{ round($usage * 100, 1) }}% · 剩余 {{ \App\Support\Money::format($budget['remaining_cents']) }}
                            @else
                                未设置有效额度
                            @endif
                        </div>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="card">
            <div class="card-header">
                <h2>账户余额</h2>
                <a class="btn btn-sm btn-outline" href="{{ route('portal.accounts.index', ['family' => $family]) }}">账户管理</a>
            </div>
            @if (empty($accounts))
                <div class="empty">还没有账户，请先在账户页创建账户。</div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>账户</th>
                            <th>类型</th>
                            <th class="num">当前余额</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td>{{ $account['name'] }}</td>
                                <td><span class="tag">{{ \App\Support\Labels::accountType($account['type']) }}</span></td>
                                <td class="num">{{ \App\Support\Money::format($account['current_balance_cents']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>最近流水</h2>
            <a class="btn btn-sm btn-outline" href="{{ route('portal.transactions.index', ['family' => $family]) }}">全部流水</a>
        </div>
        @if (empty($recent))
            <div class="empty">还没有流水记录。</div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>发生时间</th>
                        <th>类型</th>
                        <th>分类</th>
                        <th>账户</th>
                        <th>成员</th>
                        <th class="num">金额</th>
                        <th>备注</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($recent as $item)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($item['occurred_at'])->format('Y-m-d H:i') }}</td>
                            <td><span class="tag {{ $item['type'] === 'adjustment' ? 'tag-muted' : '' }}">{{ \App\Support\Labels::transactionType($item['type']) }}</span></td>
                            <td>{{ $item['category_name'] ?? '—' }}</td>
                            <td>
                                {{ $item['account_name'] ?? '—' }}
                                @if (! empty($item['to_account_name']))
                                    → {{ $item['to_account_name'] }}
                                @endif
                            </td>
                            <td>{{ $item['member_name'] ?? '—' }}</td>
                            <td class="num">{{ \App\Support\Money::format($item['amount_cents']) }}</td>
                            <td>{{ $item['note'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
@endsection
