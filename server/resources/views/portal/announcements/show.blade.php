@extends('layouts.portal')

@section('title', $announcement->title)

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $announcement->title }}</h1>
        <p class="page-desc">
            <span class="tag {{ $announcement->family_id === null ? 'tag-strong' : '' }}">
                {{ $announcement->family_id === null ? '全员公告' : ($announcement->family?->name ?? '家庭公告') }}
            </span>
            <span class="muted small" style="margin-left: 8px;">发布时间：{{ $announcement->published_at?->format('Y-m-d H:i') }}</span>
        </p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.announcements.index') }}">返回公告列表</a>
</div>

<div class="card">
    <div class="announcement-content">{!! \App\Modules\Notification\Services\AnnouncementService::sanitizeHtml($announcement->content) !!}</div>
</div>
@endsection
