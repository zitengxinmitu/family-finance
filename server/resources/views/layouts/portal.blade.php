@php
    $portalUser = auth('web')->user();
@endphp
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '家庭成员端') · 家族财务</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="{{ route('portal.dashboard') }}">
            <span class="brand-mark">家</span>家族财务 · 成员端
        </a>

        @if ($portalFamily)
            <div class="family-switch">
                <select aria-label="切换家庭" onchange="if (this.value) { window.location.href = this.value; }">
                    @foreach ($portalFamilies as $item)
                        <option value="{{ route('portal.families.dashboard', ['family' => $item['id']]) }}"
                            @selected((int) $item['id'] === (int) $portalFamily->id)>
                            {{ $item['name'] }}（{{ \App\Support\Labels::role($item['role'] ?? null) }}）
                        </option>
                    @endforeach
                </select>
            </div>
        @endif

        <nav class="nav" aria-label="主导航">
            @if ($portalFamily)
                <a class="{{ request()->routeIs('portal.families.dashboard') ? 'active' : '' }}"
                   href="{{ route('portal.families.dashboard', ['family' => $portalFamily]) }}">看板</a>
                <a class="{{ request()->routeIs('portal.transactions.*') ? 'active' : '' }}"
                   href="{{ route('portal.transactions.index', ['family' => $portalFamily]) }}">流水</a>
                <a class="{{ request()->routeIs('portal.accounts.*') ? 'active' : '' }}"
                   href="{{ route('portal.accounts.index', ['family' => $portalFamily]) }}">账户</a>
                <a class="{{ request()->routeIs('portal.categories.*') ? 'active' : '' }}"
                   href="{{ route('portal.categories.index', ['family' => $portalFamily]) }}">分类</a>
                <a class="{{ request()->routeIs('portal.budgets.*') ? 'active' : '' }}"
                   href="{{ route('portal.budgets.index', ['family' => $portalFamily]) }}">预算</a>
                <a class="{{ request()->routeIs('portal.reports.*') ? 'active' : '' }}"
                   href="{{ route('portal.reports.monthly', ['family' => $portalFamily]) }}">报表</a>
                <a class="{{ request()->routeIs('portal.members.*') || request()->routeIs('portal.invites.*') || request()->routeIs('portal.transfer') ? 'active' : '' }}"
                   href="{{ route('portal.members.index', ['family' => $portalFamily]) }}">成员</a>
                <a class="{{ request()->routeIs('portal.votes.*') ? 'active' : '' }}"
                   href="{{ route('portal.votes.index') }}">投票</a>
            @else
                <a class="{{ request()->routeIs('portal.dashboard') ? 'active' : '' }}"
                   href="{{ route('portal.dashboard') }}">开始使用</a>
            @endif
            <a class="{{ request()->routeIs('portal.announcements.*') ? 'active' : '' }}"
               href="{{ route('portal.announcements.index') }}">公告</a>
            <a class="{{ request()->routeIs('portal.messages.*') ? 'active' : '' }}"
               href="{{ route('portal.messages.index') }}">
                消息
                @if (($portalUnreadMessages ?? 0) > 0)
                    <span class="tag tag-strong">{{ $portalUnreadMessages }}</span>
                @endif
            </a>
            <a class="{{ request()->routeIs('portal.feedback.*') ? 'active' : '' }}"
               href="{{ route('portal.feedback.index') }}">反馈</a>
            <a class="{{ request()->routeIs('portal.help.*') ? 'active' : '' }}"
               href="{{ route('portal.help.index') }}">帮助</a>
            <a class="{{ request()->routeIs('portal.data-requests.*') ? 'active' : '' }}"
               href="{{ route('portal.data-requests.index') }}">数据申请</a>
            <a class="{{ request()->routeIs('portal.profile') ? 'active' : '' }}"
               href="{{ route('portal.profile') }}">个人资料</a>
        </nav>

        <div class="userbox">
            @if ($portalUser)
                <span class="who">{{ $portalUser->name }}</span>
            @endif
            <form class="inline-form" method="POST" action="{{ route('portal.logout') }}">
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

<footer class="footer">家族财务 · 家庭成员端</footer>
</body>
</html>
