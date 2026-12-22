@extends('layouts.admin')

@section('title', $user->name.' · 用户详情')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $user->name }} · 用户详情</h1>
        <p class="page-desc">用户 ID：{{ $user->id }} · 注册时间：{{ $user->created_at?->format('Y-m-d H:i') }}</p>
    </div>
    <a class="btn btn-outline" href="{{ route('admin.users.index') }}">返回用户列表</a>
</div>

<div class="grid grid-3">
    <div class="stat-card">
        <div class="stat-label">所属家庭</div>
        <div class="stat-value">{{ $memberships->count() }}</div>
        <div class="stat-sub">含创建与加入的家庭</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">创建的流水数</div>
        <div class="stat-value">{{ $createdTransactionsCount }}</div>
        <div class="stat-sub">未删除流水</div>
    </div>
    <div class="stat-card">
        <div class="stat-label">经手流水数</div>
        <div class="stat-value">{{ $memberTransactionsCount }}</div>
        <div class="stat-sub">member_id 指向该用户</div>
    </div>
</div>

<div class="card">
    <dl class="kv">
        <dt>用户 ID</dt>
        <dd>{{ $user->id }}</dd>
        <dt>姓名</dt>
        <dd>{{ $user->name }}</dd>
        <dt>邮箱</dt>
        <dd>{{ $user->email ?? '未设置' }}</dd>
        <dt>手机号</dt>
        <dd>{{ $user->phone ?? '未绑定' }}</dd>
        <dt>登录方式</dt>
        <dd>
            @if ($identities->isEmpty())
                邮箱密码
                @if ($user->email)
                    （{{ $user->email }}）
                @endif
            @else
                @foreach ($identities as $identity)
                    <span class="tag">{{ $identity->provider }}</span>
                @endforeach
            @endif
        </dd>
        <dt>注册时间</dt>
        <dd>{{ $user->created_at?->format('Y-m-d H:i:s') }}</dd>
    </dl>
</div>

<div class="card">
    <h2 class="section-title">所属家庭</h2>
    @if ($memberships->isEmpty())
        <div class="empty">该用户尚未加入任何家庭。</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>家庭 ID</th>
                    <th>家庭名称</th>
                    <th>角色</th>
                    <th>加入时间</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($memberships as $membership)
                    <tr>
                        <td>{{ $membership->family_id }}</td>
                        <td>{{ $membership->family?->name ?? '—' }}</td>
                        <td><span class="tag">{{ \App\Support\Labels::role($membership->role) }}</span></td>
                        <td>{{ $membership->joined_at?->format('Y-m-d H:i') }}</td>
                        <td>
                            @if ($membership->family)
                                <a class="btn btn-sm btn-outline" href="{{ route('admin.families.show', ['family' => $membership->family_id]) }}">家庭详情</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <h2 class="section-title">最近经手流水（最多 10 条）</h2>
    @if (empty($recent))
        <div class="empty">暂无流水记录。</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>家庭</th>
                    <th>发生时间</th>
                    <th>类型</th>
                    <th>分类</th>
                    <th>账户</th>
                    <th class="num">金额</th>
                    <th>备注</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($recent as $item)
                    <tr>
                        <td>{{ $item['family_name'] ?? '—' }}</td>
                        <td>{{ \Carbon\Carbon::parse($item['occurred_at'])->format('Y-m-d H:i') }}</td>
                        <td><span class="tag">{{ \App\Support\Labels::transactionType($item['type']) }}</span></td>
                        <td>{{ $item['category_name'] ?? '—' }}</td>
                        <td>{{ $item['account_name'] ?? '—' }}</td>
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
