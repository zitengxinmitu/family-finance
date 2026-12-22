@extends('layouts.guest')

@section('title', '成员登录')

@section('content')
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark">家</span>
            <strong style="color: var(--ink);">家族财务</strong>
        </div>
        <h1 class="auth-title">家庭成员登录</h1>
        <p class="auth-sub">使用邮箱和密码登录，查看家庭账本、预算与报表。</p>

        @include('partials.flash')

        <form method="POST" action="{{ route('portal.login.submit') }}">
            @csrf
            <div class="field">
                <label for="email">邮箱</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </div>
            <div class="field">
                <label for="password">密码</label>
                <input id="password" type="password" name="password" required autocomplete="current-password">
            </div>
            <div class="field">
                <label class="checkbox-row">
                    <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                    记住登录状态
                </label>
            </div>
            <button type="submit" class="btn btn-primary btn-block">登录</button>
        </form>

        <div class="auth-links">
            <span>还没有账号？<a href="{{ route('portal.register') }}">立即注册</a></span>
            <a href="{{ route('filament.admin.auth.login') }}">运营端入口</a>
        </div>
    </div>
</div>
@endsection
