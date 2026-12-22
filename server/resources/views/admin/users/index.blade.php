@extends('layouts.admin')

@section('title', '用户列表')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">用户列表</h1>
        <p class="page-desc">按姓名、邮箱或手机号搜索，仅查看不修改。</p>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.users.index') }}" class="filter-form">
        <div class="field">
            <label for="q">关键词</label>
            <input id="q" type="text" name="q" value="{{ $keyword }}" maxlength="100" placeholder="姓名 / 邮箱 / 手机号">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">搜索</button>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.users.index') }}">重置</a>
        </div>
    </form>
</div>

@if ($users->isEmpty())
    <div class="card">
        <div class="empty">没有符合条件的用户。</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID</th>
                <th>姓名</th>
                <th>邮箱</th>
                <th>手机号</th>
                <th class="num">所属家庭数</th>
                <th>注册时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->id }}</td>
                    <td><strong>{{ $user->name }}</strong></td>
                    <td>{{ $user->email ?? '—' }}</td>
                    <td>{{ $user->phone ?? '—' }}</td>
                    <td class="num">{{ $user->memberships_count }}</td>
                    <td>{{ $user->created_at?->format('Y-m-d H:i') }}</td>
                    <td><a class="btn btn-sm btn-outline" href="{{ route('admin.users.show', ['user' => $user->id]) }}">详情</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {!! $users->links('partials.pagination') !!}
@endif
@endsection
