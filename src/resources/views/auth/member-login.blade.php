@extends('layouts.auth')

@section('title', 'B2BMarket 會員登入')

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
        歡迎回來
    </h1>

    <p class="auth-subtitle">
        登入帳號，繼續瀏覽商品、交易與管理您的賣場。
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
        action="/member/login"
    >

        @csrf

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
                autocomplete="current-password"
                required
            >

        </div>

        <div class="form-row">

            <label class="check-label">

                <input
                    type="checkbox"
                    name="remember"
                >

                記住我

            </label>

        </div>

        <button
            class="auth-button"
            type="submit"
        >
            登入
        </button>

    </form>

    <div class="auth-links">

        <a href="/member/register">
            立即註冊
        </a>

        <a href="#">
            忘記密碼？
        </a>

    </div>

</div>

<div class="auth-footer">

    使用 B2BMarket 代表您同意平台使用條款與隱私政策。

</div>

@endsection
