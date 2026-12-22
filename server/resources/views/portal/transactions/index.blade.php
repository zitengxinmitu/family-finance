@extends('layouts.portal')

@section('title', '流水')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">流水</h1>
        <p class="page-desc">查看、筛选并维护家庭收支流水。我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
    @can('create', [\App\Modules\Ledger\Models\Transaction::class, $family])
        <a class="btn btn-primary" href="{{ route('portal.transactions.create', ['family' => $family]) }}">新增流水</a>
    @endcan
</div>

<div class="card">
    <form method="GET" action="{{ route('portal.transactions.index', ['family' => $family]) }}" class="filter-form">
        <div class="field">
            <label for="filter-period">周期</label>
            <input id="filter-period" type="month" name="period" value="{{ $filters['period'] ?? '' }}">
        </div>
        <div class="field">
            <label for="filter-type">类型</label>
            <select id="filter-type" name="type">
                <option value="">全部</option>
                @foreach (\App\Support\Labels::TRANSACTION_TYPES as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="filter-category">分类</label>
            <select id="filter-category" name="category_id">
                <option value="">全部</option>
                @foreach ($categories as $category)
                    <option value="{{ $category['id'] }}" @selected((string) ($filters['category_id'] ?? '') === (string) $category['id'])>
                        {{ $category['name'] }}（{{ \App\Support\Labels::categoryType($category['type']) }}）
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="filter-account">账户</label>
            <select id="filter-account" name="account_id">
                <option value="">全部</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account['id'] }}" @selected((string) ($filters['account_id'] ?? '') === (string) $account['id'])>{{ $account['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="filter-member">成员</label>
            <select id="filter-member" name="member_id">
                <option value="">全部</option>
                @foreach ($members as $member)
                    <option value="{{ $member['user_id'] }}" @selected((string) ($filters['member_id'] ?? '') === (string) $member['user_id'])>{{ $member['name'] }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="filter-keyword">备注关键词</label>
            <input id="filter-keyword" type="text" name="keyword" value="{{ $filters['keyword'] ?? '' }}" maxlength="50" placeholder="搜索备注">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">筛选</button>
            <a class="btn btn-sm btn-outline" href="{{ route('portal.transactions.index', ['family' => $family]) }}">重置</a>
        </div>
    </form>
</div>

@if (empty($items))
    <div class="card">
        <div class="empty">没有符合条件的流水记录。</div>
    </div>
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
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($items as $item)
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
                    <td>
                        <div class="actions">
                            @if (! empty($item['can_update']))
                                <a class="btn btn-sm btn-outline" href="{{ route('portal.transactions.edit', ['family' => $family, 'transaction' => $item['id']]) }}">编辑</a>
                            @endif
                            @if (! empty($item['can_delete']))
                                <form class="inline-form" method="POST"
                                      action="{{ route('portal.transactions.destroy', ['family' => $family, 'transaction' => $item['id']]) }}"
                                      onsubmit="return confirm('确定删除这条流水吗？删除后不可恢复。');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-ghost">删除</button>
                                </form>
                            @endif
                            @if (empty($item['can_update']) && empty($item['can_delete']))
                                <span class="muted small">只读</span>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {!! $paginator->links('partials.pagination') !!}
@endif
@endsection
