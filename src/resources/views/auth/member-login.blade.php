@extends('forum-core::layout')
@section('title', '會員登入')
@section('search-strip', '')
@section('content')
    <section class="panel auth-panel">
        <h1 class="panel-title">會員登入</h1>
        <div class="panel-body">
            <form method="post" action="{{ route('member.login') }}">
                @csrf
                <label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
                <label>密碼<input type="password" name="password" autocomplete="current-password" required></label>
                <label><span><input type="checkbox" name="remember" @checked(old('remember'))> 記住我</span></label>
                <button>登入</button>
            </form>
            <p><a href="{{ route('member.register') }}">立即註冊</a></p>
        </div>
    </section>
@endsection
