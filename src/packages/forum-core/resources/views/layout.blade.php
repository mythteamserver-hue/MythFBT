<!doctype html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')｜{{ $forumAppearance['site_name'] }}</title>
    @include('forum-core::styles')
    @yield('head')
    @stack('editor-head')
</head>
<body class="@yield('body-class')">
    <a class="skip-link" href="#main-content">跳至主要內容</a>
    <header class="site-header">
        <div class="wrap masthead">
            @section('masthead')
                <a class="brand" href="{{ \Illuminate\Support\Facades\Route::has('forum.index') ? route('forum.index') : url('/') }}"><span class="brand-mark" aria-hidden="true">B</span><span>{{ $forumAppearance['site_name'] }} <small>{{ $forumAppearance['tagline'] }}</small></span></a>
                <nav class="account-links" aria-label="帳號">
                    @if (\Illuminate\Support\Facades\Route::has('member.login'))
                        @auth('web')
                            <a href="{{ route('member.dashboard') }}">會員中心</a>
                            @if (\Illuminate\Support\Facades\Route::has('forum.member.subscriptions'))<a href="{{ route('forum.member.subscriptions') }}">追蹤</a>@endif
                            @if (\Illuminate\Support\Facades\Route::has('member.notifications'))<a href="{{ route('member.notifications') }}">通知</a>@endif
                            @include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::MemberNavigation])
                        @else
                            <a href="{{ route('member.login') }}">登入</a>
                            <a href="{{ route('member.register') }}">註冊</a>
                        @endauth
                    @endif
                </nav>
            @show
        </div>
        <div class="nav-band">
            <nav class="wrap primary-nav" aria-label="網站導覽">
                @section('navigation')
                    @if (\Illuminate\Support\Facades\Route::has('home') && !config('forum-install.standalone'))<a href="{{ route('home') }}">首頁</a>@endif
                    @if (\Illuminate\Support\Facades\Route::has('forum.index'))
                    <a href="{{ route('forum.index') }}" @if(request()->routeIs('forum.index', 'forum.board', 'forum.thread')) aria-current="page" @endif>討論區</a>
                    <a href="{{ route('announcements') }}" @if(request()->routeIs('announcements')) aria-current="page" @endif>官方公告</a>
                    <a href="{{ route('updates') }}" @if(request()->routeIs('updates')) aria-current="page" @endif>系統更新</a>
                    <a href="{{ route('forum.search') }}" @if(request()->routeIs('forum.search')) aria-current="page" @endif>搜尋</a>
                    @endif
                    @include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::PublicNavigation])
                @show
            </nav>
        </div>
    </header>
    @section('secondary-banner')
        {!! app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->render(\B2BMarket\ForumCore\Plugins\ForumHook::PageHeader, get_defined_vars()) !!}
    @show
    @section('search-strip')
        @if (\Illuminate\Support\Facades\Route::has('forum.search'))
        <div class="search-bar"><div class="wrap">
            <form class="inline-form" role="search" method="get" action="{{ route('forum.search') }}">
                <label class="search-label" for="site-search">搜尋討論</label>
                <input id="site-search" type="search" name="q" maxlength="120" placeholder="輸入關鍵字" value="{{ request()->routeIs('forum.search') ? request('q') : '' }}">
                <button>搜尋</button>
            </form>
        </div></div>
        @endif
    @show
    @yield('before-main')
    <div class="wrap @yield('frame-class')">
        @yield('sidebar')
        <main id="main-content" tabindex="-1">
            @if (isset($errors) && $errors->any())
                <ul class="notice notice-error" role="alert">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            @if (session('success'))<p class="notice" role="status">{{ session('success') }}</p>@endif
            @yield('content')
        </main>
    </div>
    <footer class="wrap site-footer">B2BMarket Forum
        @if (\Illuminate\Support\Facades\Route::has('admin.login')) · <a href="{{ route('admin.login') }}">管理中心</a>@endif
    </footer>
@stack('editor-scripts')
</body>
</html>
