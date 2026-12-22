@extends('layouts.portal')

@section('title', '系统公告')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">系统公告</h1>
        <p class="page-desc">展示全员公告及你所属家庭可见的已发布公告。</p>
    </div>
</div>

@if ($announcements->isEmpty())
    <div class="card">
        <div class="empty">暂无已发布的公告。</div>
    </div>
@else
    <div class="card">
        <div class="announcement-list">
            @foreach ($announcements as $announcement)
                <a class="announcement-item" href="{{ route('portal.announcements.show', ['announcement' => $announcement->id]) }}">
                    <div class="announcement-item-main">
                        <div class="announcement-item-head">
                            <strong>{{ $announcement->title }}</strong>
                            <span class="tag {{ $announcement->family_id === null ? 'tag-strong' : '' }}">
                                {{ $announcement->family_id === null ? '全员' : ($announcement->family?->name ?? '家庭公告') }}
                            </span>
                        </div>
                        <div class="muted small">{{ \App\Modules\Notification\Services\AnnouncementService::excerpt($announcement->content, 90) }}</div>
                    </div>
                    <span class="muted small announcement-item-date">{{ $announcement->published_at?->format('Y-m-d') }}</span>
                </a>
            @endforeach
        </div>
    </div>

    {!! $announcements->links('partials.pagination') !!}
@endif
@endsection
