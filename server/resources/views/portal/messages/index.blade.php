@extends('layouts.portal')

@section('title', '消息中心')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">消息中心</h1>
        <p class="page-desc">共 {{ $messages->total() }} 条消息，未读 {{ $unreadCount }} 条。</p>
    </div>
</div>

@if ($messages->isEmpty())
    <div class="card">
        <div class="empty">暂无消息。</div>
    </div>
@else
    <div class="card">
        <div class="announcement-list">
            @foreach ($messages as $message)
                <div class="announcement-item" style="display: block;">
                    <div class="announcement-item-main">
                        <div class="announcement-item-head">
                            <a href="{{ route('portal.messages.show', ['message' => $message->id]) }}">
                                <strong>{{ $message->title }}</strong>
                            </a>
                            <span class="tag {{ $message->read_at === null ? 'tag-strong' : '' }}">
                                {{ $message->read_at === null ? '未读' : '已读' }}
                            </span>
                            @if ($message->family)
                                <span class="tag">{{ $message->family->name }}</span>
                            @endif
                        </div>
                        <div class="muted small">{{ \Illuminate\Support\Str::limit($message->content, 100) }}</div>
                        <div class="muted small">{{ $message->created_at?->format('Y-m-d H:i') }}</div>
                    </div>
                    <div style="margin-top: 8px; display: flex; align-items: center; gap: 8px;">
                        <a class="btn btn-sm btn-outline" href="{{ route('portal.messages.show', ['message' => $message->id]) }}">查看详情</a>
                        @if ($message->read_at === null)
                            <form method="POST" action="{{ route('portal.messages.read', ['message' => $message->id]) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-ghost">标记已读</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {!! $messages->links('partials.pagination') !!}
@endif
@endsection
