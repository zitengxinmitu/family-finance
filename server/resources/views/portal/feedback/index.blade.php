@extends('layouts.portal')

@section('title', '意见反馈')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">意见反馈</h1>
        <p class="page-desc">提交问题或建议，并在这里查看处理状态与管理员回复。</p>
    </div>
</div>

<div class="card">
    <h2 class="section-title">提交反馈</h2>
    <form method="POST" action="{{ route('portal.feedback.store') }}">
        @csrf
        <div class="stack">
            <div class="field">
                <label for="feedback-subject">主题</label>
                <input id="feedback-subject" type="text" name="subject" value="{{ old('subject') }}" required maxlength="100" placeholder="请简要描述反馈主题">
            </div>
            <div class="field">
                <label for="feedback-content">反馈内容</label>
                <textarea id="feedback-content" name="content" rows="6" required maxlength="2000" placeholder="请详细描述遇到的问题或建议">{{ old('content') }}</textarea>
            </div>
            <div class="field">
                <label for="feedback-contact">联系方式（可选）</label>
                <input id="feedback-contact" type="text" name="contact" value="{{ old('contact') }}" maxlength="100" placeholder="邮箱、手机号或微信号">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">提交反馈</button>
        </div>
    </form>
</div>

<h2 class="section-title" style="margin-top: 24px;">我的反馈</h2>

@if ($feedbacks->isEmpty())
    <div class="card">
        <div class="empty">暂无反馈记录。</div>
    </div>
@else
    @foreach ($feedbacks as $feedback)
        <div class="card" style="margin-bottom: 12px;">
            <div class="announcement-item-head">
                <strong>{{ $feedback->subject }}</strong>
                <span class="tag {{ $feedback->status === \App\Modules\Notification\Models\Feedback::STATUS_RESOLVED ? 'tag-strong' : '' }}">
                    {{ \App\Support\Labels::feedbackStatus($feedback->status) }}
                </span>
                <span class="muted small">{{ $feedback->created_at?->format('Y-m-d H:i') }}</span>
            </div>
            <div style="white-space: pre-wrap; margin-top: 8px;">{{ $feedback->content }}</div>
            @if ($feedback->contact)
                <div class="muted small" style="margin-top: 6px;">联系方式：{{ $feedback->contact }}</div>
            @endif
            @if ($feedback->admin_reply !== null && $feedback->admin_reply !== '')
                <div class="alert" style="margin-top: 12px;">
                    <strong>管理员回复</strong>
                    <div style="white-space: pre-wrap; margin-top: 6px;">{{ $feedback->admin_reply }}</div>
                    <div class="muted small" style="margin-top: 6px;">
                        回复时间：{{ $feedback->replied_at?->format('Y-m-d H:i') }}
                        @if ($feedback->repliedByAdmin)
                            · {{ $feedback->repliedByAdmin->name }}
                        @endif
                    </div>
                </div>
            @else
                <div class="muted small" style="margin-top: 8px;">暂未回复</div>
            @endif
        </div>
    @endforeach

    {!! $feedbacks->links('partials.pagination') !!}
@endif
@endsection
