@extends('layouts.portal')

@section('title', $transaction ? '编辑流水' : '新增流水')

@section('content')
@php
    $isEdit = $transaction !== null;
    $showTransfer = ! $isEdit || $txType === 'transfer';
    $showCategory = ! $isEdit || in_array($txType, ['expense', 'income'], true);
    $showRefund = ! $isEdit || $txType === 'refund';
    $selectedAccount = old('account_id', $transaction['account_id'] ?? '');
    $selectedToAccount = old('to_account_id', $transaction['to_account_id'] ?? '');
    $selectedCategory = old('category_id', $transaction['category_id'] ?? '');
    $selectedMember = old('member_id', $transaction['member_id'] ?? $currentUserId);
    $selectedRelated = old('related_transaction_id', $transaction['related_transaction_id'] ?? '');
    $amountValue = old('amount_yuan', $transaction ? \App\Support\Money::toYuanInput($transaction['amount_cents']) : '');
    $occurredValue = old('occurred_at', $transaction ? \Carbon\Carbon::parse($transaction['occurred_at'])->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">{{ $isEdit ? '编辑流水' : '新增流水' }}</h1>
        <p class="page-desc">
            {{ $isEdit ? '流水类型创建后不可修改。' : '金额以元为单位填写，系统按整数分保存。' }}
        </p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.transactions.index', ['family' => $family]) }}">返回流水列表</a>
</div>

<div class="card">
    <form method="POST"
          action="{{ $isEdit ? route('portal.transactions.update', ['family' => $family, 'transaction' => $transaction['id']]) : route('portal.transactions.store', ['family' => $family]) }}">
        @csrf
        @if ($isEdit)
            @method('PUT')
            <input type="hidden" name="type" value="{{ $txType }}">
        @endif

        <div class="form-grid">
            <div class="field">
                <label for="tx-type">流水类型</label>
                @if ($isEdit)
                    <input id="tx-type-display" type="text" value="{{ \App\Support\Labels::transactionType($txType) }}" readonly>
                @else
                    <select id="tx-type" name="type" required>
                        @foreach (['expense', 'income', 'transfer', 'refund'] as $typeOption)
                            <option value="{{ $typeOption }}" @selected(old('type', 'expense') === $typeOption)>
                                {{ \App\Support\Labels::transactionType($typeOption) }}
                            </option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="field">
                <label for="amount_yuan">金额（元）</label>
                <input id="amount_yuan" type="number" name="amount_yuan" value="{{ $amountValue }}" step="0.01" min="0.01" required placeholder="例如 12.50">
            </div>

            <div class="field">
                <label for="account_id">账户</label>
                <select id="account_id" name="account_id" required>
                    <option value="">请选择账户</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account['id'] }}" @selected((string) $selectedAccount === (string) $account['id'])>
                            {{ $account['name'] }}（{{ \App\Support\Labels::accountType($account['type']) }} · {{ \App\Support\Money::format($account['current_balance_cents']) }}）
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="field">
                <label for="member_id">成员</label>
                <select id="member_id" name="member_id">
                    @foreach ($members as $member)
                        <option value="{{ $member['user_id'] }}" @selected((string) $selectedMember === (string) $member['user_id'])>
                            {{ $member['name'] }}（{{ \App\Support\Labels::role($member['role']) }}）
                        </option>
                    @endforeach
                </select>
            </div>

            @if ($showTransfer)
                <div class="field" data-show-for="transfer">
                    <label for="to_account_id">转入账户</label>
                    <select id="to_account_id" name="to_account_id">
                        <option value="">请选择转入账户</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account['id'] }}" @selected((string) $selectedToAccount === (string) $account['id'])>
                                {{ $account['name'] }}（{{ \App\Support\Money::format($account['current_balance_cents']) }}）
                            </option>
                        @endforeach
                    </select>
                    <span class="hint">转账必须选择不同的转入账户，且不能选择分类。</span>
                </div>
            @endif

            @if ($showCategory)
                <div class="field" data-show-for="expense,income">
                    <label for="category_id">分类</label>
                    <select id="category_id" name="category_id">
                        <option value="">不选分类</option>
                        <optgroup label="支出分类">
                            @foreach ($categories as $category)
                                @if ($category['type'] === 'expense')
                                    <option value="{{ $category['id'] }}" @selected((string) $selectedCategory === (string) $category['id'])>{{ $category['name'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                        <optgroup label="收入分类">
                            @foreach ($categories as $category)
                                @if ($category['type'] === 'income')
                                    <option value="{{ $category['id'] }}" @selected((string) $selectedCategory === (string) $category['id'])>{{ $category['name'] }}</option>
                                @endif
                            @endforeach
                        </optgroup>
                    </select>
                    <span class="hint">支出、退款请选择支出分类；收入请选择收入分类。</span>
                </div>
            @endif

            @if ($showRefund)
                <div class="field" data-show-for="refund">
                    <label for="related_transaction_id">关联原支出流水</label>
                    <select id="related_transaction_id" name="related_transaction_id">
                        <option value="">请选择原支出流水</option>
                        @foreach ($expenseOptions as $option)
                            <option value="{{ $option['id'] }}" @selected((string) $selectedRelated === (string) $option['id'])>{{ $option['label'] }}</option>
                        @endforeach
                    </select>
                    <span class="hint">退款分类将自动继承原支出分类。</span>
                </div>
            @endif

            <div class="field">
                <label for="occurred_at">发生时间</label>
                <input id="occurred_at" type="datetime-local" name="occurred_at" value="{{ $occurredValue }}">
            </div>

            <div class="field field-full">
                <label for="note">备注</label>
                <textarea id="note" name="note" maxlength="500" placeholder="可选，最多 500 字">{{ old('note', $transaction['note'] ?? '') }}</textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存</button>
            <a class="btn btn-outline" href="{{ route('portal.transactions.index', ['family' => $family]) }}">取消</a>
        </div>
    </form>
</div>

@if (! $isEdit)
    <script>
        (function () {
            var type = document.getElementById('tx-type');
            if (!type) return;
            function sync() {
                var value = type.value;
                document.querySelectorAll('[data-show-for]').forEach(function (el) {
                    var show = el.getAttribute('data-show-for').split(',').indexOf(value) !== -1;
                    el.style.display = show ? '' : 'none';
                    el.querySelectorAll('input, select, textarea').forEach(function (input) {
                        input.disabled = !show;
                    });
                });
            }
            type.addEventListener('change', sync);
            sync();
        })();
    </script>
@endif
@endsection
