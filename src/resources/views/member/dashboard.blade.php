@extends('forum-core::layout')
@section('title', '會員中心')
@section('content')
    <h1>B2BMarket 會員中心</h1>
    @include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::MemberDashboard])
    <section class="panel">
        <h2 class="panel-title">我的帳號</h2>
        <div class="panel-body">
            @php($member = auth('web')->user())
            <dl>
                <dt>會員編號</dt><dd>{{ $member->id }}</dd>
                <dt>會員名稱</dt><dd>{{ $member->name }}</dd>
                <dt>Email</dt><dd>{{ $member->email }}</dd>
                <dt>UUID</dt><dd>{{ $member->uuid }}</dd>
                <dt>帳號狀態</dt><dd>{{ $member->status === 'active' ? '啟用' : $member->status }}</dd>
            </dl>
            <nav class="account-links" aria-label="會員功能">
                <a href="{{ route('member.profile') }}">個人資料與帳號安全</a>
                @if (\Illuminate\Support\Facades\Route::has('forum.member.submissions'))<a href="{{ route('forum.member.submissions') }}">我的送審文章</a>@endif
                @if (\Illuminate\Support\Facades\Route::has('forum.index'))<a href="{{ route('forum.index') }}">討論區</a>@endif
                @if (\Illuminate\Support\Facades\Route::has('member.notifications'))
                    <a href="{{ route('member.notifications') }}">站內通知</a>
                    <a href="{{ route('forum.member.subscriptions') }}">追蹤主題</a>
                @endif
                @if (\Illuminate\Support\Facades\Route::has('member.listings.index'))<a href="{{ route('member.listings.index') }}">我的商品</a>@endif
            </nav>
            <form method="post" action="{{ route('member.logout') }}">@csrf <button>登出會員</button></form>
        </div>
    </section>
@endsection
