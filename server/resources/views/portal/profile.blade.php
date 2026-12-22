@extends('layouts.portal')

@section('title', '个人资料')

@section('content')
<div class="page-head">
    <div>
        <h1 class="page-title">个人资料</h1>
        <p class="page-desc">维护账号邮箱、昵称与登录密码。</p>
    </div>
</div>

<div class="two-col">
    <div class="card">
        <h2 class="section-title">基本资料</h2>
        <form method="POST" action="{{ route('portal.profile.update') }}">
            @csrf
            @method('PUT')
            <div class="stack">
                <div class="field">
                    <label for="name">姓名 / 昵称</label>
                    <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="50">
                </div>
                <div class="field">
                    <label for="email">邮箱</label>
                    <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" required>
                    <span class="hint">邮箱同时用于登录，请确保可用。</span>
                </div>
                <div class="field">
                    <label>手机号</label>
                    <input type="text" value="{{ $user->phone ?: '未绑定' }}" readonly>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">保存资料</button>
            </div>
        </form>
    </div>

    <div class="card">
        <h2 class="section-title">修改密码</h2>
        <form method="POST" action="{{ route('portal.password.update') }}">
            @csrf
            @method('PUT')
            <div class="stack">
                <div class="field">
                    <label for="current_password">当前密码</label>
                    <input id="current_password" type="password" name="current_password" required autocomplete="current-password">
                </div>
                <div class="field">
                    <label for="password">新密码</label>
                    <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
                    <span class="hint">至少 8 位字符</span>
                </div>
                <div class="field">
                    <label for="password_confirmation">确认新密码</label>
                    <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">修改密码</button>
            </div>
        </form>
    </div>
</div>
@endsection
