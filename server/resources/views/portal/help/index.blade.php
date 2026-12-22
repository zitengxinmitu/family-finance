@extends('layouts.portal')

@section('title', '帮助中心')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">帮助中心</h1>
        <p class="page-desc">共 {{ $articles->total() }} 篇帮助文章，按分类浏览或输入关键词搜索。</p>
    </div>
</div>

<div class="card">
    <form method="GET" action="{{ route('portal.help.index') }}">
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
            <div class="field" style="margin-bottom: 0; min-width: 180px;">
                <label for="help-category">分类</label>
                <select id="help-category" name="category">
                    <option value="">全部分类</option>
                    @foreach ($categories as $item)
                        <option value="{{ $item }}" @selected($category === $item)>{{ $item }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field" style="margin-bottom: 0; min-width: 220px;">
                <label for="help-keyword">关键词</label>
                <input id="help-keyword" type="text" name="q" value="{{ $keyword }}" maxlength="100" placeholder="标题或内容关键词">
            </div>
            <div class="form-actions" style="margin-top: 0;">
                <button type="submit" class="btn btn-primary">搜索</button>
                @if ($category !== '' || $keyword !== '')
                    <a class="btn btn-outline" href="{{ route('portal.help.index') }}">重置</a>
                @endif
            </div>
        </div>
    </form>
</div>

@if ($articles->isEmpty())
    <div class="card">
        <div class="empty">暂无符合条件的帮助文章。</div>
    </div>
@else
    <div class="card">
        <div class="announcement-list">
            @foreach ($articles as $article)
                <a class="announcement-item" href="{{ route('portal.help.show', ['article' => $article->id]) }}">
                    <div class="announcement-item-main">
                        <div class="announcement-item-head">
                            <strong>{{ $article->title }}</strong>
                            <span class="tag">{{ $article->category }}</span>
                        </div>
                        <div class="muted small">{{ \App\Modules\Notification\Services\HelpArticleService::excerpt($article->content, 90) }}</div>
                    </div>
                    <span class="muted small announcement-item-date">{{ $article->published_at?->format('Y-m-d') }}</span>
                </a>
            @endforeach
        </div>
    </div>

    {!! $articles->links('partials.pagination') !!}
@endif
@endsection
