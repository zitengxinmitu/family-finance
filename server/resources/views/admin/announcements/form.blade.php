@extends('layouts.admin')

@section('title', $announcement ? '编辑公告' : '新建公告')

@section('content')
@php
    $isEdit = $announcement !== null;
    $selectedFamily = old('family_id', $announcement?->family_id);
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">{{ $isEdit ? '编辑公告' : '新建公告' }}</h1>
        <p class="page-desc">{{ $isEdit ? '修改标题、范围或内容；发布/下架请在列表页操作。' : '新建公告默认为草稿，保存后可在列表页发布。' }}</p>
    </div>
    <a class="btn btn-outline" href="{{ route('admin.announcements.index') }}">返回公告列表</a>
</div>

<div class="card">
    <form method="POST"
          action="{{ $isEdit ? route('admin.announcements.update', ['announcement' => $announcement->id]) : route('admin.announcements.store') }}">
        @csrf
        @if ($isEdit)
            @method('PUT')
        @endif

        <div class="form-grid">
            <div class="field field-full">
                <label for="title">公告标题</label>
                <input id="title" type="text" name="title" value="{{ old('title', $announcement?->title) }}" maxlength="100" required placeholder="最多 100 个字符">
            </div>

            <div class="field">
                <label for="family_id">可见范围</label>
                <select id="family_id" name="family_id">
                    <option value="" @selected($selectedFamily === null || $selectedFamily === '')>全员公告（所有家庭可见）</option>
                    @foreach ($families as $family)
                        <option value="{{ $family->id }}" @selected((string) $selectedFamily === (string) $family->id)>
                            {{ $family->name }}（仅该家庭可见）
                        </option>
                    @endforeach
                </select>
                <span class="hint">选择「全员公告」时，所有登录用户均可见；选择家庭时仅该家庭成员可见。</span>
            </div>

            @if ($isEdit)
                <div class="field">
                    <label>当前状态</label>
                    <div>
                        <span class="tag {{ $announcement->status === 'published' ? '' : 'tag-muted' }}">
                            {{ \App\Support\Labels::announcementStatus($announcement->status) }}
                        </span>
                        @if ($announcement->published_at)
                            <span class="muted small">发布时间：{{ $announcement->published_at->format('Y-m-d H:i') }}</span>
                        @endif
                    </div>
                </div>
            @endif

            <div class="field field-full">
                <label for="content">公告内容</label>
                <textarea id="content" name="content" rows="10" required placeholder="请输入公告正文">{{ old('content', $announcement?->content) }}</textarea>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存</button>
            <a class="btn btn-outline" href="{{ route('admin.announcements.index') }}">取消</a>
        </div>
    </form>
</div>
@endsection
