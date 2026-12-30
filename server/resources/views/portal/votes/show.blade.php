@extends('layouts.portal')

@section('title', $vote['question'])

@section('content')
@php
    $total = (int) $vote['total'];
    $options = $vote['options'] ?? [];
    $isVersus = count($options) === 2;
    $isOpen = $vote['status'] === 'open';
    $myOptionId = $vote['my_option_id'];
    $myOptionIndex = null;
    foreach ($options as $index => $option) {
        if ($myOptionId !== null && (int) $myOptionId === (int) $option['id']) {
            $myOptionIndex = $index;
            break;
        }
    }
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

    @if ($isVersus)
        <div class="vote-versus">
            @foreach ($options as $index => $option)
                @php
                    $badge = chr(65 + $index);
                    $percent = $total > 0 ? (int) round($option['count'] / $total * 100) : 0;
                    $voters = $option['voters'] ?? [];
                @endphp
                <div class="budget-row">
                    <div class="budget-row-head">
                        <div>
                            <strong>{{ $badge }} · {{ $option['label'] }}</strong>
                            @if ($myOptionId !== null && (int) $myOptionId === (int) $option['id'])
                                <span class="tag" style="margin-left: 6px;">我的选择</span>
                            @endif
                        </div>
                        <span class="num">{{ $option['count'] }} 票 · {{ $percent }}%</span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar" style="width: {{ $percent }}%;"></div>
                    </div>
                    <div class="budget-row-meta">
                        支持的成员：
                        @forelse ($voters as $voter)
                            <span class="tag" style="margin-right: 4px;">{{ $voter['name'] ?? '未知成员' }}</span>
                        @empty
                            <span class="muted small">暂无成员选择此项</span>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="vote-option-list">
            @foreach ($options as $index => $option)
                @php
                    $badge = chr(65 + $index);
                    $percent = $total > 0 ? (int) round($option['count'] / $total * 100) : 0;
                    $voters = $option['voters'] ?? [];
                @endphp
                <div class="budget-row">
                    <div class="budget-row-head">
                        <div>
                            <strong>{{ $badge }} · {{ $option['label'] }}</strong>
                            @if ($myOptionId !== null && (int) $myOptionId === (int) $option['id'])
                                <span class="tag" style="margin-left: 6px;">我的选择</span>
                            @endif
                        </div>
                        <span class="num">{{ $option['count'] }} 票 · {{ $percent }}%</span>
                    </div>
                    <div class="progress">
                        <div class="progress-bar" style="width: {{ $percent }}%;"></div>
                    </div>
                    <div class="budget-row-meta">
                        支持的成员：
                        @forelse ($voters as $voter)
                            <span class="tag" style="margin-right: 4px;">{{ $voter['name'] ?? '未知成员' }}</span>
                        @empty
                            <span class="muted small">暂无成员选择此项</span>
                        @endforelse
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($isOpen)
        <div class="form-actions">
            @foreach ($options as $index => $option)
                @php
                    $badge = chr(65 + $index);
                    $isMine = $myOptionId !== null && (int) $myOptionId === (int) $option['id'];
                @endphp
                <form class="inline-form" method="POST" action="{{ route('portal.votes.ballot', ['vote' => $vote['id']]) }}">
                    @csrf
                    <input type="hidden" name="option_id" value="{{ $option['id'] }}">
                    <button type="submit" class="btn {{ $isMine ? 'btn-primary' : 'btn-outline' }}">
                        {{ $isMine ? '已投给 '.$badge : ($myOptionId !== null ? '改投 '.$badge : '投给 '.$badge) }}
                    </button>
                </form>
            @endforeach
            @if ($vote['can_close'])
                <form class="inline-form" method="POST" action="{{ route('portal.votes.close', ['vote' => $vote['id']]) }}"
                      onsubmit="return confirm('确定提前结束该投票吗？结束后将无法继续投票或改票。');">
                    @csrf
                    <button type="submit" class="btn btn-ghost">提前结束投票</button>
                </form>
            @endif
        </div>
        @if ($myOptionIndex !== null)
            <div class="muted small" style="margin-top: 8px;">
                你当前选择了选项 {{ chr(65 + $myOptionIndex) }} · {{ $options[$myOptionIndex]['label'] }}，可随时改票直到投票结束。
            </div>
        @endif
    @else
        <div class="alert" style="margin-top: 12px;">
            投票已结束，结果只读，无法继续投票或改票。
        </div>
    @endif
</div>
@endsection
