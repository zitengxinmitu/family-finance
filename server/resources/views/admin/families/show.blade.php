@extends('layouts.admin')

@section('title', $family->name.' · 家庭详情')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $family->name }} · 家庭详情</h1>
        <p class="page-desc">家庭 ID：{{ $family->id }} · 创建时间：{{ $family->created_at?->format('Y-m-d H:i') }}</p>
    </div>
    <a class="btn btn-outline" href="{{ route('admin.families.index') }}">返回家庭列表</a>
</div>

<div class="card">
    <dl class="kv">
        <dt>家庭名称</dt>
        <dd>{{ $family->name }}</dd>
        <dt>家庭 ID</dt>
        <dd>{{ $family->id }}</dd>
        <dt>创建者</dt>
        <dd>
            @if ($family->owner)
                <a href="{{ route('admin.users.show', ['user' => $family->owner->id]) }}">{{ $family->owner->name }}</a>
                （{{ $family->owner->email ?? '未设置邮箱' }}，用户 ID：{{ $family->owner->id }}）
            @else
                —
            @endif
        </dd>
        <dt>成员 / 账户</dt>
        <dd>{{ $counts['members'] }} 名成员 · {{ $counts['accounts'] }} 个账户</dd>
        <dt>分类 / 预算</dt>
        <dd>{{ $counts['categories'] }} 个分类 · {{ $counts['budgets'] }} 条预算</dd>
        <dt>流水 / 邀请</dt>
        <dd>{{ $counts['transactions'] }} 条流水 · {{ $counts['invites'] }} 条邀请记录</dd>
        <dt>创建时间</dt>
        <dd>{{ $family->created_at?->format('Y-m-d H:i:s') }}</dd>
    </dl>
</div>

<div class="card">
    <h2 class="section-title">成员（{{ count($members) }}）</h2>
    @if (empty($members))
        <div class="empty">暂无成员。</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>用户 ID</th>
                    <th>姓名</th>
                    <th>角色</th>
                    <th>是否创建者</th>
                    <th>加入时间</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($members as $member)
                    <tr>
                        <td>{{ $member['user_id'] }}</td>
                        <td>{{ $member['name'] ?? '—' }}</td>
                        <td><span class="tag">{{ \App\Support\Labels::role($member['role']) }}</span></td>
                        <td>{{ $member['is_owner'] ? '是' : '否' }}</td>
                        <td>{{ $member['joined_at'] ? \Carbon\Carbon::parse($member['joined_at'])->format('Y-m-d H:i') : '—' }}</td>
                        <td><a class="btn btn-sm btn-outline" href="{{ route('admin.users.show', ['user' => $member['user_id']]) }}">用户详情</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <h2 class="section-title">账户（{{ count($accounts) }}）</h2>
    @if (empty($accounts))
        <div class="empty">暂无账户。</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
                    <th>账户名称</th>
                    <th>类型</th>
                    <th class="num">初始余额</th>
                    <th class="num">当前余额</th>
                    <th>状态</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($accounts as $account)
                    <tr>
                        <td>{{ $account['id'] }}</td>
                        <td>{{ $account['name'] }}</td>
                        <td><span class="tag">{{ \App\Support\Labels::accountType($account['type']) }}</span></td>
                        <td class="num">{{ \App\Support\Money::format($account['initial_balance_cents']) }}</td>
                        <td class="num">{{ \App\Support\Money::format($account['current_balance_cents']) }}</td>
                        <td>{{ $account['archived'] ? '已归档' : '使用中' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <h2 class="section-title">最近流水（最多 15 条）</h2>
    @if (empty($recent))
        <div class="empty">暂无流水。</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>ID</th>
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
                        <td>{{ $item['id'] }}</td>
                        <td>{{ \Carbon\Carbon::parse($item['occurred_at'])->format('Y-m-d H:i') }}</td>
                        <td><span class="tag">{{ \App\Support\Labels::transactionType($item['type']) }}</span></td>
                        <td>{{ $item['category_name'] ?? '—' }}</td>
                        <td>
                            {{ $item['account_name'] ?? '—' }}
                            @if (! empty($item['to_account_name'])) → {{ $item['to_account_name'] }} @endif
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
@endsection
