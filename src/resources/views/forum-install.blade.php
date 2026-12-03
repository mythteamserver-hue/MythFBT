@extends('forum-core::layout')
@section('title', '安裝論壇')
@section('search-strip', '')
@section('navigation')
    <strong style="color:white">B2BMarket Forum</strong>
@endsection

@section('content')
    <h1>安裝論壇</h1>
    <p>輸入啟動程式顯示的安裝代碼，並建立第一位管理員。</p>
    <form method="post" action="{{ route('forum.install.store') }}">
        @csrf
        <label>安裝代碼<input type="password" name="install_token" maxlength="256" required autocomplete="off"></label>
        <label>管理員名稱<input name="name" value="{{ old('name') }}" maxlength="100" required autocomplete="name"></label>
        <label>電子郵件<input type="email" name="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email"></label>
        <label>密碼（至少 12 字元）<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
        <button>完成安裝</button>
    </form>
@endsection
