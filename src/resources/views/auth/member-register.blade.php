@extends('layouts.auth')

@section('title', 'B2BMarket 會員註冊')

@section('content')

<div class="auth-header">

    <div class="brand">

        <div class="brand-mark">
            B2
        </div>

        <div class="brand-text">

            <strong>
                B2BMarket
            </strong>

            <span>
                Marketplace
            </span>

        </div>

    </div>

    <h1 class="auth-title">
        建立會員帳號
    </h1>

    <p class="auth-subtitle">
        註冊後即可購買商品、收藏商品，並申請成為賣家。
    </p>

</div>

<div class="auth-body">

    @if ($errors->any())

        <div class="error-box">

            @foreach ($errors->all() as $error)

                <div>
                    {{ $error }}
                </div>

            @endforeach

        </div>

    @endif

    <form
        method="POST"
        action="/member/register"
    >

        @csrf

        <div class="form-group">

            <label class="form-label">
                顯示名稱
            </label>

            <input
                class="form-control"
                type="text"
                name="name"
                value="{{ old('name') }}"
                autocomplete="name"
                required
            >

        </div>

        <div class="form-group">

            <label class="form-label">
                Email
            </label>

            <input
                class="form-control"
                type="email"
                name="email"
                value="{{ old('email') }}"
                autocomplete="email"
                required
            >

        </div>

        <div class="form-group">

            <label class="form-label">
                密碼
            </label>

            <input
                class="form-control"
                type="password"
                name="password"
                autocomplete="new-password"
                required
            >

        </div>

        <div class="form-group">

            <label class="form-label">
                再次輸入密碼
            </label>

            <input
                class="form-control"
                type="password"
                name="password_confirmation"
                autocomplete="new-password"
                required
            >

        </div>

        <button
            class="auth-button"
            type="submit"
        >
            建立帳號
        </button>

    </form>

    <div class="auth-links">

        <a href="/member/login">
            已有帳號？返回登入
        </a>

    </div>

</div>

<div class="auth-footer">

    B2BMarket 提供二手交易、一般商品與代購服務。

</div>

@endsection
