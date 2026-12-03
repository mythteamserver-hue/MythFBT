@extends('forum-core::layout')
@section('title', '個人資料與帳號安全')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
<h1>個人資料與帳號安全</h1>
<p><a href="{{ route('member.dashboard') }}">會員中心</a> · 會員 #{{ $account->id }}</p>
@if($memberCard)<section class="panel"><h2 class="panel-title">我的會員名牌與狀態</h2><div class="panel-body">@include('community.author-card', ['card'=>$memberCard])<p class="label">HP／MP 由管理員維護；EXP 依網站成長規則累積。稱號與勳章不會變更帳號權限。</p></div></section>@endif
<section class="panel"><h2 class="panel-title">我的資料</h2><div class="panel-body">
@include('account.profile-form', ['isAdmin' => false])
@if($account->profile?->is_public)<p><a href="{{ route('member.public-profile', $account->uuid) }}">查看公開個人頁面</a></p>@endif
</div></section>
@endsection
