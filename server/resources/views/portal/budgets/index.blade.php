@extends('layouts.portal')

@section('title', '预算')

@section('content')
@php
    $nextPeriod = \Carbon\Carbon::createFromFormat('Y-m', $period)->addMonth()->format('Y-m');
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">预算</h1>
        <p class="page-desc">当前周期：{{ $period }} · 我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
    <form method="GET" action="{{ route('portal.budgets.index', ['family' => $family]) }}" class="actions">
        <input type="month" name="period" value="{{ $period }}" aria-label="选择周期" style="width:auto;">
        <button type="submit" class="btn btn-outline">切换周期</button>
    </form>
</div>

@if ($canManage)
    <div class="two-col">
        <div class="card">
            <h2 class="section-title">设置预算（{{ $period }}）</h2>
            <form method="POST" action="{{ route('portal.budgets.update', ['family' => $family]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="period" value="{{ $period }}">

                <div class="field">
                    <label for="total_amount_yuan">总预算（元）</label>
                    <input id="total_amount_yuan" type="number" name="total_amount_yuan" step="0.01" min="0"
                           value="{{ old('total_amount_yuan', $totalAmountCents !== null ? \App\Support\Money::toYuanInput($totalAmountCents) : '') }}"
                           placeholder="留空表示不设置总预算">
                </div>

                <h3 class="section-title" style="margin-top: 16px;">分类预算（元）</h3>
                @if (empty($categories))
                    <div class="empty">还没有支出分类，请先在分类页创建支出分类。</div>
                @else
                    <div class="table-wrap">
                        <table class="table" style="min-width: 0;">
                            <thead>
                            <tr>
                                <th>支出分类</th>
                                <th>预算金额（元）</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($categories as $category)
                                <tr>
                                    <td>{{ $category['name'] }}</td>
                                    <td>
                                        <input type="number" name="category_amounts[{{ $category['id'] }}]" step="0.01" min="0"
                                               value="{{ old('category_amounts.'.$category['id'], isset($categoryAmounts[$category['id']]) ? \App\Support\Money::toYuanInput($categoryAmounts[$category['id']]) : '') }}"
                                               placeholder="留空表示不设置">
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">保存预算</button>
                </div>
            </form>
        </div>

        <div>
            <div class="card">
                <h2 class="section-title">复制预算</h2>
                <p class="muted small" style="margin-bottom: 12px;">将源周期的预算复制到目标周期，已有相同项会被覆盖。</p>
                <form method="POST" action="{{ route('portal.budgets.copy', ['family' => $family]) }}">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="from_period">源周期</label>
                            <input id="from_period" type="month" name="from_period" value="{{ old('from_period', $period) }}" required>
                        </div>
                        <div class="field">
                            <label for="to_period">目标周期</label>
                            <input id="to_period" type="month" name="to_period" value="{{ old('to_period', $nextPeriod) }}" required>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-outline" onclick="return confirm('确定复制预算到目标周期吗？');">复制预算</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header">
        <h2>预算执行情况（{{ $period }}）</h2>
        <a class="btn btn-sm btn-outline" href="{{ route('portal.reports.budget-vs-actual', ['family' => $family, 'period' => $period]) }}">预算 vs 实际报表</a>
    </div>

    @if (empty($items))
        <div class="empty">该周期尚未设置预算。</div>
    @else
        @foreach ($items as $item)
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
                    <span class="num">{{ \App\Support\Money::format($item['used_cents']) }} / {{ \App\Support\Money::format($item['amount_cents']) }}</span>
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
    @endif
</div>
@endsection
