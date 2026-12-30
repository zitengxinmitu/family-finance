@extends('layouts.portal')

@section('title', '家庭投票')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">家庭投票</h1>
        <p class="page-desc">{{ $family->name }} · 我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
    @if ($canCreate)
        <a class="btn btn-primary" href="{{ route('portal.votes.create') }}">发起投票</a>
    @endif
</div>

<div class="card">
    <form method="GET" action="{{ route('portal.votes.index') }}" class="filter-form">
        <div class="field">
            <label for="filter-status">状态</label>
            <select id="filter-status" name="status">
                <option value="">全部</option>
                <option value="open" @selected($status === 'open')>进行中</option>
                <option value="closed" @selected($status === 'closed')>已结束</option>
            </select>
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">筛选</button>
            <a class="btn btn-sm btn-outline" href="{{ route('portal.votes.index') }}">重置</a>
        </div>
    </form>
</div>

@if ($votes->isEmpty())
    <div class="card">
        <div class="empty">暂无投票记录。</div>
    </div>
@else
    @foreach ($votes as $vote)
        @php
            $total = (int) $vote['total'];
            $options = $vote['options'] ?? [];
            $isVersus = count($options) === 2;
            $myOptionId = $vote['my_option_id'];
        @endphp
        <div class="card" style="margin-bottom: 12px;">
            <div class="card-header">
                <div>
                    <a href="{{ route('portal.votes.show', ['vote' => $vote['id']]) }}">
                        <strong>{{ $vote['question'] }}</strong>
                    </a>
                    <div class="muted small" style="margin-top: 4px;">
                        发起人：{{ $vote['created_by']['name'] ?? '未知' }}
                        · 截止时间：{{ $vote['ends_at'] ?? '不限' }}
                        · 参与人数：{{ $total }}
                    </div>
                </div>
                <span class="tag {{ $vote['status'] === 'open' ? 'tag-strong' : 'tag-muted' }}">
                    {{ $vote['status'] === 'open' ? '进行中' : '已结束' }}
                </span>
            </div>

            @if ($isVersus)
                @php
                    $optionA = $options[0];
                    $optionB = $options[1];
                    $percentA = $total > 0 ? (int) round($optionA['count'] / $total * 100) : 0;
                    $percentB = $total > 0 ? (int) round($optionB['count'] / $total * 100) : 0;
                @endphp
                <div class="vote-versus">
                    <div class="budget-row">
                        <div class="budget-row-head">
                            <div>
                                <strong>A · {{ $optionA['label'] }}</strong>
                                @if ($myOptionId !== null && (int) $myOptionId === (int) $optionA['id'])
                                    <span class="tag" style="margin-left: 6px;">我的选择</span>
                                @endif
                            </div>
                            <span class="num">{{ $optionA['count'] }} 票 · {{ $percentA }}%</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar" style="width: {{ $percentA }}%;"></div>
                        </div>
                    </div>

                    <div class="budget-row">
                        <div class="budget-row-head">
                            <div>
                                <strong>B · {{ $optionB['label'] }}</strong>
                                @if ($myOptionId !== null && (int) $myOptionId === (int) $optionB['id'])
                                    <span class="tag" style="margin-left: 6px;">我的选择</span>
                                @endif
                            </div>
                            <span class="num">{{ $optionB['count'] }} 票 · {{ $percentB }}%</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar" style="width: {{ $percentB }}%;"></div>
                        </div>
                    </div>
                </div>
            @else
                <div class="vote-option-list">
                    @foreach ($options as $index => $option)
                        @php
                            $badge = chr(65 + $index);
                            $percent = $total > 0 ? (int) round($option['count'] / $total * 100) : 0;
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
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="form-actions">
                <a class="btn btn-sm btn-outline" href="{{ route('portal.votes.show', ['vote' => $vote['id']]) }}">查看详情</a>
            </div>
        </div>
    @endforeach

    {!! $votes->links('partials.pagination') !!}
@endif
@endsection
