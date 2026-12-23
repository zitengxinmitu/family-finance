@extends('layouts.portal')

@section('title', '发起投票')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">发起投票</h1>
        <p class="page-desc">{{ $family->name }} · 发起一个 A/B 二选一投票，邀请家庭成员参与决策。</p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.votes.index') }}">返回投票列表</a>
</div>

<div class="card">
    <form id="vote-create-form" method="POST" action="{{ route('portal.votes.store') }}">
        @csrf
        <div class="stack">
            <div class="field">
                <label for="vote-question">投票问题</label>
                <input id="vote-question" type="text" name="question" value="{{ old('question') }}"
                       required maxlength="100" placeholder="例如：周末家庭聚餐去哪">
            </div>
            <div class="field">
                <label for="vote-description">投票说明（可选）</label>
                <textarea id="vote-description" name="description" rows="4" maxlength="500"
                          placeholder="补充背景或说明">{{ old('description') }}</textarea>
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="vote-option-a">选项 A</label>
                    <input id="vote-option-a" type="text" name="option_a" value="{{ old('option_a') }}"
                           required maxlength="50" placeholder="例如：火锅">
                </div>
                <div class="field">
                    <label for="vote-option-b">选项 B</label>
                    <input id="vote-option-b" type="text" name="option_b" value="{{ old('option_b') }}"
                           required maxlength="50" placeholder="例如：烧烤">
                </div>
            </div>
            <div class="field">
                <label for="vote-ends-at">截止时间（可选）</label>
                <input id="vote-ends-at" type="datetime-local" name="ends_at" value="{{ old('ends_at') }}"
                       min="{{ now()->format('Y-m-d\TH:i') }}">
                <div class="muted small">不填写表示不设截止时间；填写时必须晚于当前时间。</div>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">发起投票</button>
            <a class="btn btn-outline" href="{{ route('portal.votes.index') }}">取消</a>
        </div>
    </form>
</div>

<script>
    (function () {
        var form = document.getElementById('vote-create-form');
        if (!form) {
            return;
        }
        form.addEventListener('submit', function (event) {
            var a = (form.querySelector('#vote-option-a').value || '').trim();
            var b = (form.querySelector('#vote-option-b').value || '').trim();
            if (a !== '' && b !== '' && a.toLowerCase() === b.toLowerCase()) {
                event.preventDefault();
                alert('两个选项不能相同');
                return;
            }
            var endsAt = form.querySelector('#vote-ends-at').value;
            if (endsAt) {
                var time = new Date(endsAt).getTime();
                if (!isNaN(time) && time <= Date.now()) {
                    event.preventDefault();
                    alert('截止时间必须晚于当前时间');
                }
            }
        });
    })();
</script>
@endsection
