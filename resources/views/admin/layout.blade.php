<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5d800">
    <title>@yield('title', 'Admin') · Agilixbiz</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body class="admin-body">
    <div class="admin-shell">
        <aside class="admin-sidebar">
            <a class="admin-brand" href="{{ route('admin.dashboard') }}"><span class="admin-brand__mark">a</span><span>agilix<span>biz</span><small>STORE ADMIN</small></span></a>
            <span class="admin-sidebar__label">WORKSPACE</span>
            <nav class="admin-nav" aria-label="Admin navigation">
                <a href="{{ route('admin.dashboard') }}" @class(['is-active' => request()->routeIs('admin.dashboard')])><span class="admin-nav__icon">◫</span>Overview</a>
                <a href="{{ route('admin.account.edit') }}" @class(['is-active' => request()->routeIs('admin.account.*')])><span class="admin-nav__icon" aria-hidden="true">◉</span>Account settings</a>
                <a href="{{ route('admin.branding.edit') }}" @class(['is-active' => request()->routeIs('admin.branding.*')])><span class="admin-nav__icon" aria-hidden="true">◈</span>Store branding</a>
                <a href="{{ route('admin.slides.index') }}" @class(['is-active' => request()->routeIs('admin.slides.*')])><span class="admin-nav__icon">▧</span>Homepage slides</a>
                <a href="{{ route('admin.products.index') }}" @class(['is-active' => request()->routeIs('admin.products.*') && ! request()->routeIs('admin.products.incomplete', 'admin.products.incomplete.bulk.*', 'admin.products.archive')])><span class="admin-nav__icon">▦</span>Products</a>
                <a href="{{ route('admin.catalog-import') }}" @class(['is-active' => request()->routeIs('admin.catalog-import')])><span class="admin-nav__icon">⇧</span>Import catalogue</a>
                <a href="{{ route('admin.products.incomplete') }}" @class(['is-active' => request()->routeIs('admin.products.incomplete', 'admin.products.incomplete.bulk.*')])><span class="admin-nav__icon" aria-hidden="true">◩</span>Incomplete products</a>
                <a href="{{ route('admin.categories.index') }}" @class(['is-active' => request()->routeIs('admin.categories.*')])><span class="admin-nav__icon">▤</span>Categories</a>
                <a href="{{ route('admin.products.archive') }}" @class(['is-active' => request()->routeIs('admin.products.archive')])><span class="admin-nav__icon" aria-hidden="true">↺</span>Archive</a>
            </nav>
            <div class="admin-sidebar__bottom">
                <a href="{{ route('home') }}" target="_blank" rel="noopener">View storefront <span>↗</span></a>
                <div class="admin-user">
                    <span class="admin-user__avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="admin-user__name"><strong>{{ auth()->user()->name }}</strong><small>Administrator</small></span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button class="admin-logout" type="submit">Sign out</button>
                    </form>
                </div>
            </div>
        </aside>

        <main class="admin-main">
            <header class="admin-topbar">
                <div><span class="admin-topbar__eyebrow">AGILIXBIZ / ADMIN</span><span class="admin-topbar__page">@yield('breadcrumb', 'Overview')</span></div>
                <a class="admin-topbar__store" href="{{ route('home') }}" target="_blank" rel="noopener">View storefront <span>↗</span></a>
            </header>
            <section class="admin-content">
                @if (session('success'))
                    <div class="admin-alert admin-alert--success" role="status">{{ session('success') }}</div>
                @endif
                @if (session('error'))
                    <div class="admin-alert admin-alert--error" role="alert">{{ session('error') }}</div>
                @endif
                @yield('content')
            </section>
            <footer class="admin-footer"><span>© {{ date('Y') }} Agilixbiz</span><span>Good tech, good people.</span></footer>
        </main>
    </div>
</body>
</html>
