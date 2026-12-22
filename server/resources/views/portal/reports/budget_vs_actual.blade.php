@extends('layouts.portal')

@section('title', '预算 vs 实际')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">预算 vs 实际</h1>
        <p class="page-desc">统计周期：{{ $period }} · 对比各预算额度与实际发生额。</p>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="{{ route('portal.reports.monthly', ['family' => $family, 'period' => $period]) }}">月度报表</a>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('portal.reports.budget-vs-actual', ['family' => $family]) }}" class="actions">
        <input type="month" name="period" value="{{ $period }}" aria-label="选择周期" style="width:auto;">
        <button type="submit" class="btn btn-primary">查看报表</button>
    </form>
</div>

@if (empty($report['items']))
    <div class="card">
        <div class="empty">该周期尚未设置预算，<a href="{{ route('portal.budgets.index', ['family' => $family, 'period' => $period]) }}">去设置预算</a>。</div>
    </div>
@else
    <div class="card">
        @foreach ($report['items'] as $item)
            @php
                $usage = $item['usage'];
                $percent = $usage === null ? 0 : min(100, (int) round($usage * 100));
            @endphp
            <div class="budget-row">
                <div class="budget-row-head">
                    <div>
                        <strong>{{ $item['scope'] === 'total' ? '总预算' : ($item['category_name'] ?? '分类预算') }}</strong>
                        <span class="tag tag-muted" style="margin-left: 6px;">{{ \App\Support\Labels::budgetScope($item['scope']) }}</span>
                    </div>
                    <span class="num">实际 {{ \App\Support\Money::format($item['actual_cents']) }} / 预算 {{ \App\Support\Money::format($item['amount_cents']) }}</span>
                </div>
                <div class="progress">
                    <div class="progress-bar {{ $item['exceeded'] ? 'over' : '' }}" style="width: {{ $percent }}%;"></div>
                </div>
                <div class="budget-row-meta">
                    @if ($item['exceeded'])
                        <span class="tag tag-strong">已超支 {{ \App\Support\Money::format(abs($item['remaining_cents'])) }}</span>
                    @elseif ($usage !== null)
                        已使用 {{ round($usage * 100, 1) }}% · 剩余 {{ \App\Support\Money::format($item['remaining_cents']) }}
                    @else
                        预算为 0，无法计算使用率
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
