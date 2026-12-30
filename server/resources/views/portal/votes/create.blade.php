@extends('layouts.portal')

@section('title', '发起投票')

@section('content')
@php
    $oldOptions = old('options', ['', '']);
    if (! is_array($oldOptions)) {
        $oldOptions = [];
    }
    $oldOptions = array_values($oldOptions);
    if (count($oldOptions) < 2) {
        $oldOptions = array_pad($oldOptions, 2, '');
    }
    $oldOptions = array_slice($oldOptions, 0, 10);
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">发起投票</h1>
        <p class="page-desc">{{ $family->name }} · 发起一个 2–10 个自定义选项的投票，邀请家庭成员参与决策。</p>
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
            <div class="field">
                <label>投票选项（2–10 个）</label>
                <div id="vote-options" class="stack" style="gap: 10px;">
                    @foreach ($oldOptions as $index => $option)
                        <div class="vote-option-row" style="display: flex; gap: 8px; align-items: center;">
                            <input type="text" name="options[]" value="{{ is_string($option) ? $option : '' }}"
                                   required maxlength="50"
                                   placeholder="选项 {{ $index + 1 }}，例如：{{ $index === 0 ? '火锅' : ($index === 1 ? '烧烤' : '日料') }}"
                                   aria-label="选项 {{ $index + 1 }}">
                            <button type="button" class="btn btn-sm btn-ghost vote-option-remove"
                                    @if (count($oldOptions) <= 2) style="display: none;" @endif>删除</button>
                        </div>
                    @endforeach
                </div>
                <div class="form-actions" style="margin-top: 8px;">
                    <button type="button" id="vote-option-add" class="btn btn-sm btn-outline">添加选项</button>
                    <span class="muted small" id="vote-option-count">已添加 {{ count($oldOptions) }} 个选项（至少 2 个，最多 10 个）</span>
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
        var container = document.getElementById('vote-options');
        var addButton = document.getElementById('vote-option-add');
        var countLabel = document.getElementById('vote-option-count');
        if (!form || !container || !addButton) {
            return;
        }

        var MIN_OPTIONS = 2;
        var MAX_OPTIONS = 10;

        function rows() {
            return Array.prototype.slice.call(container.querySelectorAll('.vote-option-row'));
        }

        function refresh() {
            var list = rows();
            list.forEach(function (row, index) {
                var input = row.querySelector('input');
                var remove = row.querySelector('.vote-option-remove');
                if (input) {
                    input.placeholder = '选项 ' + (index + 1) + '，例如：' + (index === 0 ? '火锅' : (index === 1 ? '烧烤' : '日料'));
                    input.setAttribute('aria-label', '选项 ' + (index + 1));
                }
                if (remove) {
                    remove.style.display = list.length <= MIN_OPTIONS ? 'none' : '';
                }
            });
            addButton.disabled = list.length >= MAX_OPTIONS;
            if (countLabel) {
                countLabel.textContent = '已添加 ' + list.length + ' 个选项（至少 2 个，最多 10 个）';
            }
        }

        addButton.addEventListener('click', function () {
            if (rows().length >= MAX_OPTIONS) {
                return;
            }
            var row = document.createElement('div');
            row.className = 'vote-option-row';
            row.style.cssText = 'display: flex; gap: 8px; align-items: center;';
            row.innerHTML = '<input type="text" name="options[]" required maxlength="50">' +
                '<button type="button" class="btn btn-sm btn-ghost vote-option-remove">删除</button>';
            container.appendChild(row);
            refresh();
            row.querySelector('input').focus();
        });

        container.addEventListener('click', function (event) {
            var button = event.target.closest('.vote-option-remove');
            if (!button || rows().length <= MIN_OPTIONS) {
                return;
            }
            button.closest('.vote-option-row').remove();
            refresh();
        });

        form.addEventListener('submit', function (event) {
            var inputs = rows().map(function (row) {
                return row.querySelector('input');
            }).filter(Boolean);
            var labels = inputs.map(function (input) {
                return (input.value || '').trim();
            });

            if (labels.length < MIN_OPTIONS) {
                event.preventDefault();
                alert('至少需要 2 个选项');
                return;
            }
            if (labels.length > MAX_OPTIONS) {
                event.preventDefault();
                alert('最多只能设置 10 个选项');
                return;
            }

            var seen = {};
            for (var i = 0; i < labels.length; i++) {
                if (labels[i] === '') {
                    event.preventDefault();
                    alert('选项不能为空');
                    inputs[i].focus();
                    return;
                }
                var key = labels[i].toLowerCase();
                if (seen[key]) {
                    event.preventDefault();
                    alert('选项不能重复');
                    inputs[i].focus();
                    return;
                }
                seen[key] = true;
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

        refresh();
    })();
</script>
@endsection
