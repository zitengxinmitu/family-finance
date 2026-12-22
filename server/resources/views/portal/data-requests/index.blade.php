@extends('layouts.portal')

@section('title', '数据申请')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">数据申请</h1>
        <p class="page-desc">提交个人数据导出或删除申请，并在这里查看处理进度与管理员备注。仅显示你本人的申请记录。</p>
    </div>
</div>

<div class="card">
    <div class="alert">
        <strong>重要提示：</strong>数据删除申请仅提交申请并进入人工处理流程，<strong>系统不会自动删除你的任何数据</strong>。管理员会人工核实处理，并在备注中说明处理结果。
    </div>
</div>

<div class="card">
    <h2 class="section-title">提交申请</h2>
    <form method="POST" action="{{ route('portal.data-requests.store') }}">
        @csrf
        <div class="stack">
            <div class="field">
                <label for="data-request-type">申请类型</label>
                <select id="data-request-type" name="type" required>
                    <option value="export" @selected(old('type', 'export') === 'export')>数据导出（导出我的资料与家庭账本数据）</option>
                    <option value="delete" @selected(old('type') === 'delete')>数据删除（仅提交申请，由人工处理，不自动删除）</option>
                </select>
            </div>
            @if ($families->isNotEmpty())
                <div class="field">
                    <label for="data-request-family">关联家庭（可选）</label>
                    <select id="data-request-family" name="family_id">
                        <option value="">不指定（账户级申请）</option>
                        @foreach ($families as $family)
                            <option value="{{ $family->id }}" @selected((string) old('family_id') === (string) $family->id)>
                                {{ $family->name }}
                            </option>
                        @endforeach
                    </select>
                    <span class="hint">如仅针对某个家庭的数据提出申请，可选择对应家庭。</span>
                </div>
            @endif
            <div class="field">
                <label for="data-request-reason">申请原因</label>
                <textarea id="data-request-reason" name="reason" rows="4" required maxlength="1000" placeholder="请说明申请导出或删除数据的原因">{{ old('reason') }}</textarea>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">提交申请</button>
        </div>
    </form>
</div>

<h2 class="section-title" style="margin-top: 24px;">我的申请</h2>

@if ($dataRequests->isEmpty())
    <div class="card">
        <div class="empty">暂无数据申请记录。</div>
    </div>
@else
    @foreach ($dataRequests as $dataRequest)
        <div class="card" style="margin-bottom: 12px;">
            <div class="announcement-item-head">
                <strong>{{ $dataRequest->typeLabel() }}</strong>
                <span class="tag {{ in_array($dataRequest->status, ['completed', 'processing'], true) ? 'tag-strong' : '' }}">
                    {{ $dataRequest->statusLabel() }}
                </span>
                @if ($dataRequest->family)
                    <span class="tag">{{ $dataRequest->family->name }}</span>
                @endif
                <span class="muted small">{{ $dataRequest->created_at?->format('Y-m-d H:i') }}</span>
            </div>
            <div style="white-space: pre-wrap; margin-top: 8px;">{{ $dataRequest->reason }}</div>

            @if ($dataRequest->type === \App\Modules\Auth\Models\DataRequest::TYPE_DELETE)
                <div class="muted small" style="margin-top: 6px;">删除申请仅走人工处理流程，系统不会自动删除数据。</div>
            @endif

            @if ($dataRequest->admin_note !== null && $dataRequest->admin_note !== '')
                <div class="alert" style="margin-top: 12px;">
                    <strong>管理员备注</strong>
                    <div style="white-space: pre-wrap; margin-top: 6px;">{{ $dataRequest->admin_note }}</div>
                    <div class="muted small" style="margin-top: 6px;">
                        处理时间：{{ $dataRequest->handled_at?->format('Y-m-d H:i') }}
                        @if ($dataRequest->handledByAdmin)
                            · {{ $dataRequest->handledByAdmin->name }}
                        @endif
                    </div>
                </div>
            @elseif ($dataRequest->handled_at)
                <div class="muted small" style="margin-top: 8px;">
                    处理时间：{{ $dataRequest->handled_at->format('Y-m-d H:i') }}
                    @if ($dataRequest->handledByAdmin)
                        · {{ $dataRequest->handledByAdmin->name }}
                    @endif
                </div>
            @else
                <div class="muted small" style="margin-top: 8px;">等待管理员处理</div>
            @endif

            @if ($dataRequest->type === \App\Modules\Auth\Models\DataRequest::TYPE_EXPORT && $dataRequest->file_path)
                <div style="margin-top: 12px;">
                    <a class="btn btn-sm btn-outline" href="{{ route('portal.data-requests.download', ['dataRequest' => $dataRequest->id]) }}">下载导出包</a>
                </div>
            @endif
        </div>
    @endforeach

    {!! $dataRequests->links('partials.pagination') !!}
@endif
@endsection
