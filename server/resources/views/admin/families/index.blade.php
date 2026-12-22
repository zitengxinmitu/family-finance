@extends('layouts.admin')

@section('title', '家庭列表')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">家庭列表</h1>
        <p class="page-desc">按家庭名称、创建者姓名或邮箱搜索，仅查看不修改。</p>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.families.index') }}" class="filter-form">
        <div class="field">
            <label for="q">关键词</label>
            <input id="q" type="text" name="q" value="{{ $keyword }}" maxlength="100" placeholder="家庭名称 / 创建者姓名 / 邮箱">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">搜索</button>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.families.index') }}">重置</a>
        </div>
    </form>
</div>

@if ($families->isEmpty())
    <div class="card">
        <div class="empty">没有符合条件的家庭。</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID</th>
                <th>家庭名称</th>
                <th>创建者</th>
                <th>创建者邮箱</th>
                <th class="num">成员数</th>
                <th class="num">账户数</th>
                <th class="num">流水数</th>
                <th>创建时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($families as $family)
                <tr>
                    <td>{{ $family->id }}</td>
                    <td><strong>{{ $family->name }}</strong></td>
                    <td>{{ $family->owner?->name ?? '—' }}</td>
                    <td>{{ $family->owner?->email ?? '—' }}</td>
                    <td class="num">{{ $family->members_count }}</td>
                    <td class="num">{{ $family->accounts_count }}</td>
                    <td class="num">{{ $family->transactions_count }}</td>
                    <td>{{ $family->created_at?->format('Y-m-d H:i') }}</td>
                    <td><a class="btn btn-sm btn-outline" href="{{ route('admin.families.show', ['family' => $family->id]) }}">详情</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {!! $families->links('partials.pagination') !!}
@endif
@endsection
