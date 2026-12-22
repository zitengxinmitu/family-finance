@extends('layouts.guest')

@section('title', '成员注册')

@section('content')
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark">家</span>
            <strong style="color: var(--ink);">家族财务</strong>
        </div>
        <h1 class="auth-title">注册成员账号</h1>
        <p class="auth-sub">注册后可创建自己的家庭，或凭邀请码加入已有家庭。</p>

        @include('partials.flash')

        <form method="POST" action="{{ route('portal.register.submit') }}">
            @csrf
            <div class="field">
                <label for="name">姓名 / 昵称</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" required maxlength="50" autofocus>
            </div>
            <div class="field">
                <label for="email">邮箱</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
            </div>
            <div class="field">
                <label for="password">密码</label>
                <input id="password" type="password" name="password" required minlength="8" autocomplete="new-password">
                <span class="hint">至少 8 位字符</span>
            </div>
            <div class="field">
                <label for="password_confirmation">确认密码</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary btn-block">注册并登录</button>
        </form>

        <div class="auth-links">
            <span>已有账号？<a href="{{ route('portal.login') }}">返回登录</a></span>
        </div>
    </div>
</div>
@endsection
