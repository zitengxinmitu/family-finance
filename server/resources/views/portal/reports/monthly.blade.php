@extends('layouts.portal')

@section('title', '月度报表')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">报表</h1>
        <p class="page-desc">统计周期：{{ $period }} · 转账与对账调整不计入收支，退款冲减支出。</p>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="{{ route('portal.reports.budget-vs-actual', ['family' => $family, 'period' => $period]) }}">预算 vs 实际</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('portal.reports.monthly', ['family' => $family]) }}" class="actions">
        <input type="month" name="period" value="{{ $period }}" aria-label="选择周期" style="width:auto;">
        <button type="submit" class="btn btn-primary">查看报表</button>
    </form>
</div>

<div class="grid grid-3">
    <div class="stat-card">
        <div class="stat-label">收入</div>
        <div class="stat-value">{{ \App\Support\Money::format($report['income_cents']) }}</div>
        <div class="stat-sub">{{ $report['period'] }}</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">支出</div>
        <div class="stat-value">{{ \App\Support\Money::format($report['expense_cents']) }}</div>
        <div class="stat-sub">支出减退款</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">结余</div>
        <div class="stat-value">{{ \App\Support\Money::format($report['balance_cents']) }}</div>
        <div class="stat-sub">收入 - 支出</div>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <h2 class="section-title">按分类汇总</h2>
        @if (empty($report['by_category']))
            <div class="empty">该周期暂无分类汇总数据。</div>
        @else
            <div class="table-wrap">
                <table class="table" style="min-width: 0;">
                    <thead>
                    <tr>
                        <th>分类</th>
                        <th>类型</th>
                        <th class="num">金额</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($report['by_category'] as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td><span class="tag">{{ \App\Support\Labels::categoryType($row['type']) }}</span></td>
                            <td class="num">{{ \App\Support\Money::format($row['amount_cents']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card">
        <h2 class="section-title">按成员汇总</h2>
        @if (empty($report['by_member']))
            <div class="empty">该周期暂无成员汇总数据。</div>
        @else
            <div class="table-wrap">
                <table class="table" style="min-width: 0;">
                    <thead>
                    <tr>
                        <th>成员</th>
                        <th class="num">收入</th>
                        <th class="num">支出</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($report['by_member'] as $row)
                        <tr>
                            <td>{{ $row['name'] ?? '未知成员' }}</td>
                            <td class="num">{{ \App\Support\Money::format($row['income_cents']) }}</td>
                            <td class="num">{{ \App\Support\Money::format($row['expense_cents']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
