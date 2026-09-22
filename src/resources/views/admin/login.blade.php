@extends('layouts.auth')

@section('title', 'B2BMarket 管理中心')

@section('theme', 'admin-theme')

@section('content')

<div class="auth-header">

    <div class="brand">

        <div class="brand-mark">
            A
        </div>

        <div class="brand-text">

            <strong>
                B2BMarket
            </strong>

            <span>
                Administration
            </span>

        </div>

    </div>

    <h1 class="auth-title">
        管理員登入
    </h1>

    <p class="auth-subtitle">
        僅限授權管理人員進入後台管理系統。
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
        action="/admin/login"
    >

        @csrf

        <div class="form-group">

            <label class="form-label">
                管理員 Email
            </label>

            <input
                class="form-control"
                type="email"
                name="email"
                value="{{ old('email') }}"
                autocomplete="username"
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

        

        <button
            class="auth-button"
            type="submit"
        >
            登入管理中心
        </button>

    </form>

</div>

<div class="auth-footer">

    管理操作將於後續版本加入稽核與操作紀錄。

</div>

@endsection

