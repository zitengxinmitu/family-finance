<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status ?? 500 }} · 家族财务</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="error-page">
    <div class="error-box">
        <div class="error-code">{{ $status ?? 500 }}</div>
        <p class="error-msg">{{ $message ?? '请求处理失败' }}</p>
        <div class="form-actions" style="justify-content:center;">
            <a class="btn btn-primary" href="{{ url('/') }}">返回首页</a>
            @if (request()->is('admin') || request()->is('admin/*'))
                <a class="btn btn-outline" href="{{ route('filament.admin.auth.login') }}">运营端登录</a>
            @else
                <a class="btn btn-outline" href="{{ route('portal.login') }}">成员端登录</a>
            @endif
        </div>
    </div>
</div>
</body>
</html>
