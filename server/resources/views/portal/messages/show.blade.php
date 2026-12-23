@extends('layouts.portal')

@section('title', $message->title)

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $message->title }}</h1>
        <p class="page-desc">
            <span class="tag">已读</span>
            @if ($message->family)
                <span class="tag">{{ $message->family->name }}</span>
            @endif
            <span class="muted small" style="margin-left: 8px;">
                发送时间：{{ $message->created_at?->format('Y-m-d H:i') }}
            </span>
        </p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.messages.index') }}">返回消息列表</a>
</div>

<div class="card">
    <div style="white-space: pre-wrap; line-height: 1.7;">{{ $message->content }}</div>
</div>
@endsection
