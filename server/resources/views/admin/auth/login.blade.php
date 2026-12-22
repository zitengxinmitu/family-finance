@extends('layouts.guest')

@section('title', '运营端登录')

@section('content')
<div class="auth-page">
    <div class="auth-card">
        <div class="auth-brand">
            <span class="brand-mark">运</span>
            <strong style="color: var(--ink);">家族财务 · 平台运营端</strong>
        </div>
        <h1 class="auth-title">运营端登录</h1>
        <p class="auth-sub">仅限平台运营管理员使用，只读查看用户、家庭与审计日志，并可维护系统公告。</p>

        @include('partials.flash')

        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf
            <div class="field">
                <label for="email">管理员邮箱</label>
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
            <span>初始管理员请通过 <code>php artisan admin:create</code> 创建</span>
            <a href="{{ route('portal.login') }}">成员端入口</a>
        </div>
    </div>
</div>
@endsection
