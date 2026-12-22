@extends('layouts.admin')

@section('title', '系统公告')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">系统公告</h1>
        <p class="page-desc">发布全员或指定家庭可见的公告；草稿仅后台可见，下架后门户与小程序不再展示。</p>
    </div>
    <a class="btn btn-primary" href="{{ route('admin.announcements.create') }}">新建公告</a>
</div>

<div class="card">
    <form method="GET" action="{{ route('admin.announcements.index') }}" class="filter-form">
        <div class="field">
            <label for="status">状态</label>
            <select id="status" name="status">
                <option value="">全部状态</option>
                @foreach (\App\Modules\Notification\Models\Announcement::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="scope">范围</label>
            <select id="scope" name="scope">
                <option value="">全部范围</option>
                <option value="global" @selected(($filters['scope'] ?? '') === 'global')>全员公告</option>
                <option value="family" @selected(($filters['scope'] ?? '') === 'family')>家庭公告</option>
            </select>
        </div>
        <div class="field">
            <label for="family_id">指定家庭</label>
            <select id="family_id" name="family_id">
                <option value="">全部家庭</option>
                @foreach ($families as $family)
                    <option value="{{ $family->id }}" @selected((string) ($filters['family_id'] ?? '') === (string) $family->id)>
                        {{ $family->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="q">关键词</label>
            <input id="q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" placeholder="公告标题 / 内容">
        </div>
        <div class="filter-actions">
            <button type="submit" class="btn btn-sm btn-primary">筛选</button>
            <a class="btn btn-sm btn-outline" href="{{ route('admin.announcements.index') }}">重置</a>
        </div>
    </form>
</div>

@if ($announcements->isEmpty())
    <div class="card">
        <div class="empty">没有符合条件的公告。</div>
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID</th>
                <th>标题</th>
                <th>范围</th>
                <th>状态</th>
                <th>发布时间</th>
                <th>创建人</th>
                <th>创建时间</th>
                <th>操作</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($announcements as $announcement)
                <tr>
                    <td>{{ $announcement->id }}</td>
                    <td>
                        <strong>{{ $announcement->title }}</strong>
                        <div class="muted small">{{ \Illuminate\Support\Str::limit($announcement->content, 48) }}</div>
                    </td>
                    <td>
                        @if ($announcement->family_id === null)
                            <span class="tag tag-strong">全员</span>
                        @else
                            <span class="tag">{{ $announcement->family?->name ?? '家庭 #'.$announcement->family_id }}</span>
                        @endif
                    </td>
                    <td>
                        <span class="tag {{ $announcement->status === 'published' ? '' : 'tag-muted' }}">
                            {{ \App\Support\Labels::announcementStatus($announcement->status) }}
                        </span>
                    </td>
                    <td>{{ $announcement->published_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>{{ $announcement->admin?->name ?? '—' }}</td>
                    <td>{{ $announcement->created_at?->format('Y-m-d H:i') }}</td>
                    <td>
                        <div class="actions">
                            <a class="btn btn-sm btn-outline" href="{{ route('admin.announcements.edit', ['announcement' => $announcement->id]) }}">编辑</a>
                            @if ($announcement->status === 'published')
                                <form class="inline-form" method="POST"
                                      action="{{ route('admin.announcements.unpublish', ['announcement' => $announcement->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline">下架</button>
                                </form>
                            @else
                                <form class="inline-form" method="POST"
                                      action="{{ route('admin.announcements.publish', ['announcement' => $announcement->id]) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-primary">发布</button>
                                </form>
                            @endif
                            <form class="inline-form" method="POST"
                                  action="{{ route('admin.announcements.destroy', ['announcement' => $announcement->id]) }}"
                                  onsubmit="return confirm('确定删除公告「{{ $announcement->title }}」吗？此操作不可撤销。');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-ghost">删除</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    {!! $announcements->links('partials.pagination') !!}
@endif
@endsection
