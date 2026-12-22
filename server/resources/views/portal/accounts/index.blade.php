@extends('layouts.portal')

@section('title', '账户')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">账户</h1>
        <p class="page-desc">维护家庭资金账户，当前余额由初始余额与流水自动计算。我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
</div>

@if ($canManage)
    <div class="card">
        <h2 class="section-title">新增账户</h2>
        <form method="POST" action="{{ route('portal.accounts.store', ['family' => $family]) }}">
            @csrf
            <div class="form-grid form-grid-3">
                <div class="field">
                    <label for="new-account-name">账户名称</label>
                    <input id="new-account-name" type="text" name="name" value="{{ old('name') }}" required maxlength="100" placeholder="例如：工资卡">
                </div>
                <div class="field">
                    <label for="new-account-type">账户类型</label>
                    <select id="new-account-type" name="type" required>
                        @foreach (\App\Support\Labels::ACCOUNT_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'cash') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="new-account-balance">初始余额（元）</label>
                    <input id="new-account-balance" type="number" name="initial_balance_yuan" value="{{ old('initial_balance_yuan', '0.00') }}" step="0.01" placeholder="0.00">
                </div>
                <div class="field">
                    <label for="new-account-sort">排序</label>
                    <input id="new-account-sort" type="number" name="sort" value="{{ old('sort', 0) }}" step="1">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">创建账户</button>
            </div>
        </form>
    </div>
@endif

@if (empty($accounts))
    <div class="card">
        <div class="empty">还没有账户。{{ $canManage ? '请在上方创建第一个账户。' : '请联系家庭管理员创建账户。' }}</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>账户名称</th>
                <th>类型</th>
                <th class="num">初始余额</th>
                <th class="num">当前余额</th>
                <th>状态</th>
                <th>排序</th>
                @if ($canManage)
                    <th>操作</th>
                @endif
            </tr>
            </thead>
            <tbody>
            @foreach ($accounts as $account)
                <tr>
                    <td>
                        <strong>{{ $account['name'] }}</strong>
                        @if ($canManage)
                            <details class="edit-panel">
                                <summary>编辑</summary>
                                <div class="edit-box">
                                    <form method="POST" action="{{ route('portal.accounts.update', ['family' => $family, 'account' => $account['id']]) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="form-grid">
                                            <div class="field">
                                                <label>账户名称</label>
                                                <input type="text" name="name" value="{{ $account['name'] }}" required maxlength="100">
                                            </div>
                                            <div class="field">
                                                <label>账户类型</label>
                                                <select name="type" required>
                                                    @foreach (\App\Support\Labels::ACCOUNT_TYPES as $value => $label)
                                                        <option value="{{ $value }}" @selected($account['type'] === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <label>初始余额（元）</label>
                                                <input type="number" name="initial_balance_yuan" value="{{ \App\Support\Money::toYuanInput($account['initial_balance_cents']) }}" step="0.01" required>
                                            </div>
                                            <div class="field">
                                                <label>排序</label>
                                                <input type="number" name="sort" value="{{ $account['sort'] }}" step="1">
                                            </div>
                                            <div class="field field-full">
                                                <input type="hidden" name="archived" value="0">
                                                <label class="checkbox-row">
                                                    <input type="checkbox" name="archived" value="1" @checked($account['archived'])>
                                                    归档该账户
                                                </label>
                                            </div>
                                        </div>
                                        <div class="form-actions">
                                            <button type="submit" class="btn btn-sm btn-primary">保存修改</button>
                                        </div>
                                    </form>
                                </div>
                            </details>
                        @endif
                    </td>
                    <td><span class="tag">{{ \App\Support\Labels::accountType($account['type']) }}</span></td>
                    <td class="num">{{ \App\Support\Money::format($account['initial_balance_cents']) }}</td>
                    <td class="num"><strong>{{ \App\Support\Money::format($account['current_balance_cents']) }}</strong></td>
                    <td>
                        @if ($account['archived'])
                            <span class="tag tag-muted">已归档</span>
                        @else
                            <span class="tag">使用中</span>
                        @endif
                    </td>
                    <td>{{ $account['sort'] }}</td>
                    @if ($canManage)
                        <td>
                            <form class="inline-form" method="POST"
                                  action="{{ route('portal.accounts.destroy', ['family' => $family, 'account' => $account['id']]) }}"
                                  onsubmit="return confirm('确定删除账户「{{ $account['name'] }}」吗？被流水引用的账户需改为归档。');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-ghost">删除</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
