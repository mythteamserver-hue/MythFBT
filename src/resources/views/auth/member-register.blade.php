@extends('forum-core::layout')
@section('title', '會員註冊')
@section('search-strip', '')
@section('content')
    <section class="panel auth-panel">
        <h1 class="panel-title">建立會員帳號</h1>
        <div class="panel-body">
            <form method="post" action="{{ route('member.register') }}">
                @csrf
                <label>顯示名稱<input name="name" value="{{ old('name') }}" autocomplete="name" required></label>
                <label>Email<input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
                <label>密碼<input type="password" name="password" autocomplete="new-password" required></label>
                <label>再次輸入密碼<input type="password" name="password_confirmation" autocomplete="new-password" required></label>
                <button>建立帳號</button>
            </form>
            <p><a href="{{ route('member.login') }}">已有帳號？返回登入</a></p>
        </div>
    </section>
@endsection
