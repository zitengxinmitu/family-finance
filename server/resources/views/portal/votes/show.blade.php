@extends('layouts.portal')

@section('title', $vote['question'])

@section('content')
@php
    $total = (int) $vote['total'];
    $percentA = $total > 0 ? (int) round($vote['option_a']['count'] / $total * 100) : 0;
    $percentB = $total > 0 ? (int) round($vote['option_b']['count'] / $total * 100) : 0;
    $isOpen = $vote['status'] === 'open';
    $votersA = $vote['voters']['a'] ?? [];
    $votersB = $vote['voters']['b'] ?? [];
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">{{ $vote['question'] }}</h1>
        <p class="page-desc">
            <span class="tag {{ $isOpen ? 'tag-strong' : 'tag-muted' }}">{{ $isOpen ? '进行中' : '已结束' }}</span>
            <span class="muted small" style="margin-left: 8px;">
                发起人：{{ $vote['created_by']['name'] ?? '未知' }}
                · 截止时间：{{ $vote['ends_at'] ?? '不限' }}
                · 参与人数：{{ $total }}
            </span>
        </p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.votes.index') }}">返回投票列表</a>
</div>

@if ($vote['description'] !== '')
    <div class="card" style="margin-bottom: 12px;">
        <div style="white-space: pre-wrap;">{{ $vote['description'] }}</div>
    </div>
@endif

<div class="card">
    <div class="card-header">
        <h2>投票结果</h2>
        <span class="muted small">共 {{ $total }} 人参与</span>
    </div>

    <div class="budget-row">
        <div class="budget-row-head">
            <div>
                <strong>A · {{ $vote['option_a']['label'] }}</strong>
                @if ($vote['my_choice'] === 'a')
                    <span class="tag" style="margin-left: 6px;">我的选择</span>
                @endif
            </div>
            <span class="num">{{ $vote['option_a']['count'] }} 票 · {{ $percentA }}%</span>
        </div>
        <div class="progress">
            <div class="progress-bar" style="width: {{ $percentA }}%;"></div>
        </div>
        <div class="budget-row-meta">
            支持的成员：
            @forelse ($votersA as $voter)
                <span class="tag" style="margin-right: 4px;">{{ $voter['name'] ?? '未知成员' }}</span>
            @empty
                <span class="muted small">暂无成员选择此项</span>
            @endforelse
        </div>
    </div>

    <div class="budget-row">
        <div class="budget-row-head">
            <div>
                <strong>B · {{ $vote['option_b']['label'] }}</strong>
                @if ($vote['my_choice'] === 'b')
                    <span class="tag" style="margin-left: 6px;">我的选择</span>
                @endif
            </div>
            <span class="num">{{ $vote['option_b']['count'] }} 票 · {{ $percentB }}%</span>
        </div>
        <div class="progress">
            <div class="progress-bar" style="width: {{ $percentB }}%;"></div>
        </div>
        <div class="budget-row-meta">
            支持的成员：
            @forelse ($votersB as $voter)
                <span class="tag" style="margin-right: 4px;">{{ $voter['name'] ?? '未知成员' }}</span>
            @empty
                <span class="muted small">暂无成员选择此项</span>
            @endforelse
        </div>
    </div>

    @if ($isOpen)
        <div class="form-actions">
            <form class="inline-form" method="POST" action="{{ route('portal.votes.ballot', ['vote' => $vote['id']]) }}">
                @csrf
                <input type="hidden" name="choice" value="a">
                <button type="submit" class="btn {{ $vote['my_choice'] === 'a' ? 'btn-primary' : 'btn-outline' }}">
                    {{ $vote['my_choice'] === 'a' ? '已投给 A' : ($vote['my_choice'] === 'b' ? '改投 A' : '投给 A') }}
                </button>
            </form>
            <form class="inline-form" method="POST" action="{{ route('portal.votes.ballot', ['vote' => $vote['id']]) }}">
                @csrf
                <input type="hidden" name="choice" value="b">
                <button type="submit" class="btn {{ $vote['my_choice'] === 'b' ? 'btn-primary' : 'btn-outline' }}">
                    {{ $vote['my_choice'] === 'b' ? '已投给 B' : ($vote['my_choice'] === 'a' ? '改投 B' : '投给 B') }}
                </button>
            </form>
            @if ($vote['can_close'])
                <form class="inline-form" method="POST" action="{{ route('portal.votes.close', ['vote' => $vote['id']]) }}"
                      onsubmit="return confirm('确定提前结束该投票吗？结束后将无法继续投票或改票。');">
                    @csrf
                    <button type="submit" class="btn btn-ghost">提前结束投票</button>
                </form>
            @endif
        </div>
        @if ($vote['my_choice'] !== null)
            <div class="muted small" style="margin-top: 8px;">
                你当前选择了选项 {{ strtoupper($vote['my_choice']) }}，可随时改票直到投票结束。
            </div>
        @endif
    @else
        <div class="alert" style="margin-top: 12px;">
            投票已结束，结果只读，无法继续投票或改票。
        </div>
    @endif
</div>
@endsection
