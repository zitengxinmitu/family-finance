@php
    $adminUser = auth('admin')->user();
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '运营端') · 家族财务</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="{{ route('admin.dashboard') }}">
            <span class="brand-mark">运</span>家族财务 · 平台运营端
        </a>

        <nav class="nav" aria-label="运营端导航">
            <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
               href="{{ route('admin.dashboard') }}">看板</a>
            <a class="{{ request()->routeIs('admin.families.*') ? 'active' : '' }}"
               href="{{ route('admin.families.index') }}">家庭</a>
            <a class="{{ request()->routeIs('admin.users.*') ? 'active' : '' }}"
               href="{{ route('admin.users.index') }}">用户</a>
            <a class="{{ request()->routeIs('admin.announcements.*') ? 'active' : '' }}"
               href="{{ route('admin.announcements.index') }}">公告</a>
            <a class="{{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}"
               href="{{ route('admin.audit-logs.index') }}">审计日志</a>
        </nav>

        <div class="userbox">
            @if ($adminUser)
                <span class="who">{{ $adminUser->name }}</span>
            @endif
            <form class="inline-form" method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-ghost">退出</button>
            </form>
        </div>
    </div>
</header>

<main class="page">
    <div class="container">
        @include('partials.flash')
        @yield('content')
    </div>
</main>

<footer class="footer">家族财务 · 平台运营端（账目只读）</footer>
</body>
</html>
