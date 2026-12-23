@extends('layouts.portal')

@section('title', $article->title)

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">{{ $article->title }}</h1>
        <p class="page-desc">
            <span class="tag">{{ $article->category }}</span>
            <span class="muted small" style="margin-left: 8px;">发布时间：{{ $article->published_at?->format('Y-m-d H:i') }}</span>
        </p>
    </div>
    <a class="btn btn-outline" href="{{ route('portal.help.index') }}">返回帮助中心</a>
</div>

<div class="card">
    <div class="announcement-content">{!! \App\Modules\Notification\Services\HelpArticleService::sanitizeHtml($article->content) !!}</div>
</div>
@endsection
