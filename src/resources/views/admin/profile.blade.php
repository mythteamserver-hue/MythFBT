@extends('forum-core::admin-layout')
@section('title', '我的管理員資料')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
<h1>我的管理員資料</h1>
<p>管理員 #{{ $account->id }} · {{ $account->role }} · {{ $account->status }}</p>
<section class="panel"><h2 class="panel-title">帳號資料與安全</h2><div class="panel-body">
@include('account.profile-form', ['isAdmin' => true])
</div></section>
@endsection
