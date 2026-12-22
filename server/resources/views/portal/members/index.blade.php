@extends('layouts.portal')

@section('title', '成员')

@section('content')
@php
    $currentUserId = (int) auth('web')->id();
    $otherMembers = array_values(array_filter($members, fn ($m) => (int) $m['user_id'] !== $currentUserId));
@endphp

<div class="page-head">
    <div>
        <h1 class="page-title">家庭成员</h1>
        <p class="page-desc">管理家庭成员、邀请码与角色。我的角色：{{ \App\Support\Labels::role($role) }}</p>
    </div>
</div>

@if (session('invite'))
    @php
        $newInvite = session('invite');
    @endphp
    <div class="invite-banner">
        <div class="muted small">新生成的邀请码（一次性使用，请及时告知受邀成员）</div>
        <div class="invite-code">{{ $newInvite['code'] }}</div>
        <div class="muted small">
            角色：{{ \App\Support\Labels::role($newInvite['role']) }} · 有效期至 {{ \Carbon\Carbon::parse($newInvite['expires_at'])->format('Y-m-d H:i') }}
        </div>
    </div>
@endif

<div class="card">
    <div class="card-header">
        <h2>成员列表</h2>
        <span class="muted small">共 {{ count($members) }} 人</span>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>成员</th>
                <th>邮箱</th>
                <th>角色</th>
                <th>加入时间</th>
                @if ($isAdmin)
                    <th>操作</th>
                @endif
            </tr>
            </thead>
            <tbody>
            @foreach ($members as $member)
                <tr>
                    <td>
                        <strong>{{ $member['name'] ?? '未知用户' }}</strong>
                        @if ($member['is_owner'])
                            <span class="tag tag-strong" style="margin-left: 4px;">创建者</span>
                        @endif
                        @if ((int) $member['user_id'] === $currentUserId)
                            <span class="tag tag-muted" style="margin-left: 4px;">我</span>
                        @endif
                    </td>
                    <td>{{ $emails[$member['user_id']] ?? '—' }}</td>
                    <td><span class="tag">{{ \App\Support\Labels::role($member['role']) }}</span></td>
                    <td>{{ $member['joined_at'] ? \Carbon\Carbon::parse($member['joined_at'])->format('Y-m-d H:i') : '—' }}</td>
                    @if ($isAdmin)
                        <td>
                            <div class="actions">
                                @if (! $member['is_owner'])
                                    <form class="inline-form actions" method="POST"
                                          action="{{ route('portal.members.update', ['family' => $family, 'userId' => $member['user_id']]) }}">
                                        @csrf
                                        @method('PATCH')
                                        <select name="role" aria-label="修改角色" style="width:auto;">
                                            @foreach (\App\Support\Labels::ROLES as $value => $label)
                                                <option value="{{ $value }}" @selected($member['role'] === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-outline">保存</button>
                                    </form>
                                    @if ((int) $member['user_id'] !== $currentUserId)
                                        <form class="inline-form" method="POST"
                                              action="{{ route('portal.members.destroy', ['family' => $family, 'userId' => $member['user_id']]) }}"
                                              onsubmit="return confirm('确定将「{{ $member['name'] }}」移出家庭吗？');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-ghost">移除</button>
                                        </form>
                                    @endif
                                @else
                                    <span class="muted small">创建者角色不可变更</span>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

@if ($isAdmin)
    <div class="two-col">
        <div class="card">
            <h2 class="section-title">生成邀请码</h2>
            <p class="muted small" style="margin-bottom: 12px;">邀请码一次性使用，受邀成员凭码加入后获得所选角色。</p>
            <form method="POST" action="{{ route('portal.invites.store', ['family' => $family]) }}">
                @csrf
                <div class="form-grid">
                    <div class="field">
                        <label for="invite-role">邀请角色</label>
                        <select id="invite-role" name="role" required>
                            @foreach (\App\Support\Labels::ROLES as $value => $label)
                                <option value="{{ $value }}" @selected(old('role', 'member') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="invite-days">有效期（天）</label>
                        <input id="invite-days" type="number" name="expires_in_days" min="1" max="30" value="{{ old('expires_in_days', 7) }}">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">生成邀请码</button>
                </div>
            </form>
        </div>

        <div class="card">
            <h2 class="section-title">转让家庭创建者</h2>
            @if ($isOwner)
                @if (empty($otherMembers))
                    <div class="empty">家庭中暂无其他成员可转让。</div>
                @else
                    <p class="muted small" style="margin-bottom: 12px;">转让后新创建者自动成为管理员，你将保留管理员角色。</p>
                    <form method="POST" action="{{ route('portal.transfer', ['family' => $family]) }}"
                          onsubmit="return confirm('确定转让家庭创建者身份吗？此操作不可撤销。');">
                        @csrf
                        <div class="field">
                            <label for="transfer-user">新创建者</label>
                            <select id="transfer-user" name="user_id" required>
                                <option value="">请选择成员</option>
                                @foreach ($otherMembers as $member)
                                    <option value="{{ $member['user_id'] }}" @selected((string) old('user_id') === (string) $member['user_id'])>
                                        {{ $member['name'] }}（{{ \App\Support\Labels::role($member['role']) }}）
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline">转让创建者</button>
                        </div>
                    </form>
                @endif
            @else
                <div class="empty">仅家庭创建者可转让创建者身份。</div>
            @endif
        </div>
    </div>

    <div class="card">
        <h2 class="section-title">最近邀请记录</h2>
        @if (empty($invites))
            <div class="empty">暂无邀请记录。</div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>邀请码</th>
                        <th>角色</th>
                        <th>状态</th>
                        <th>过期时间</th>
                        <th>创建时间</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($invites as $invite)
                        @php
                            $expired = \Carbon\Carbon::parse($invite['expires_at'])->isPast();
                            $status = $invite['used_at'] ? '已使用' : ($expired ? '已过期' : '有效');
                        @endphp
                        <tr>
                            <td><code>{{ $invite['code'] }}</code></td>
                            <td><span class="tag">{{ \App\Support\Labels::role($invite['role']) }}</span></td>
                            <td>
                                <span class="tag {{ $status === '有效' ? '' : 'tag-muted' }}">{{ $status }}</span>
                            </td>
                            <td>{{ \Carbon\Carbon::parse($invite['expires_at'])->format('Y-m-d H:i') }}</td>
                            <td>{{ \Carbon\Carbon::parse($invite['created_at'])->format('Y-m-d H:i') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@else
    <div class="card">
        <div class="empty">仅家庭管理员可生成邀请码、调整成员角色与移除成员。</div>
    </div>
@endif
@endsection
