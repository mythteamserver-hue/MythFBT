@extends('forum-core::layout')

@section('frame-class', 'admin-frame')
@section('body-class', 'admin-surface')
@section('search-strip', '')
@section('secondary-banner', '')

@section('masthead')
    <a class="brand" href="{{ \Illuminate\Support\Facades\Route::has('admin.dashboard') ? route('admin.dashboard') : route('forum.admin.index') }}">
        <span class="brand-mark" aria-hidden="true">B</span><span>B2BMarket <small>管理中心</small></span>
    </a>
    @if (\Illuminate\Support\Facades\Route::has('admin.logout'))
        <form class="inline-form" method="post" action="{{ route('admin.logout') }}">@csrf <button>登出</button></form>
    @endif
@endsection

@section('navigation')
    @if (\Illuminate\Support\Facades\Route::has('admin.dashboard'))
        <a href="{{ route('admin.dashboard') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>管理首頁</a>
    @endif
    @if (\Illuminate\Support\Facades\Route::has('forum.index'))
        <a href="{{ route('forum.index') }}">查看論壇前台</a>
    @endif
@endsection

@section('sidebar')
    @php($role = ($actor ?? app(\B2BMarket\ForumCore\Identity\ForumIdentity::class)->administrator())?->role->value)
    <aside class="admin-sidebar">
        <h2 class="panel-title">論壇管理</h2>
        <nav aria-label="論壇管理">
            @include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::AdminNavigation])
            @if (\Illuminate\Support\Facades\Route::has('admin.profile'))<a href="{{ route('admin.profile') }}">我的管理員資料</a>@endif
            @if (\Illuminate\Support\Facades\Route::has('forum.admin.index') && in_array($role, ['moderator', 'admin', 'super_admin'], true))
                <a href="{{ route('forum.admin.index') }}" @if(request()->routeIs('forum.admin.index', 'forum.admin.show')) aria-current="page" @endif>論壇審核</a>
                <a href="{{ route('forum.admin.reports') }}" @if(request()->routeIs('forum.admin.reports*')) aria-current="page" @endif>檢舉管理</a>
                <a href="{{ route('forum.admin.reviews') }}" @if(request()->routeIs('forum.admin.reviews*')) aria-current="page" @endif>文章送審</a>
                @if ($role !== 'moderator')
                    <a href="{{ route('forum.admin.appearance') }}" @if(request()->routeIs('forum.admin.appearance*')) aria-current="page" @endif>前台風格編輯</a>
                    <a href="{{ route('forum.admin.publish') }}" @if(request()->routeIs('forum.admin.publish*')) aria-current="page" @endif>發布官方文章</a>
                @endif
                @if ($role === 'super_admin')
                    <a href="{{ route('forum.admin.boards') }}" @if(request()->routeIs('forum.admin.boards*', 'forum.admin.categories*')) aria-current="page" @endif>分類與階層版面</a>
                    <a href="{{ route('forum.admin.permissions') }}" @if(request()->routeIs('forum.admin.permissions*')) aria-current="page" @endif>群組與版面權限</a>
                    <a href="{{ route('forum.admin.plugins.index') }}" @if(request()->routeIs('forum.admin.plugins.*')) aria-current="page" @endif>插件管理</a>
                @endif
            @endif
        </nav>
    </aside>
@endsection
