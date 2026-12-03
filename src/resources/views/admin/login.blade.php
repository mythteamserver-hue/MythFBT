@extends('forum-core::layout')
@section('title', '管理員登入')
@section('search-strip', '')
@section('content')
    <section class="panel auth-panel">
        <h1 class="panel-title">管理員登入</h1>
        <div class="panel-body">
            <p class="label">使用管理員帳號進入 B2BMarket 管理中心。</p>
            <form method="post" action="{{ route('admin.login') }}">
                @csrf
                <label>管理員 Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
                <label>密碼<input type="password" name="password" autocomplete="current-password" required></label>
                <button>登入管理中心</button>
            </form>
        </div>
    </section>
@endsection
