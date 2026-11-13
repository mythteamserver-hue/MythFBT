<!DOCTYPE html>
<html lang="zh-TW">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>B2BMarket 會員中心</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;

            display: grid;
            place-items: center;

            font-family:
                "Microsoft JhengHei",
                Arial,
                sans-serif;

            background:
                linear-gradient(
                    135deg,
                    #07111f,
                    #0c2038
                );

            color: #18212f;
        }

        .card {
            width: min(92%, 520px);
            padding: 36px;
            border-radius: 14px;
            background: #ffffff;

            box-shadow:
                0 25px 70px
                rgba(0, 0, 0, .32);
        }

        h1 {
            margin-top: 0;
        }

        .success {
            margin-bottom: 22px;
            padding: 12px 14px;
            border-radius: 8px;
            color: #166534;
            background: #dcfce7;
        }

        .item {
            padding: 12px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .label {
            color: #64748b;
            font-size: 13px;
        }

        .value {
            margin-top: 4px;
            font-weight: 600;
            word-break: break-all;
        }

        .logout-button {
            width: 100%;
            height: 46px;

            margin-top: 26px;

            border: 0;
            border-radius: 8px;

            cursor: pointer;

            color: #ffffff;
            background: #2563eb;

            font-size: 15px;
            font-weight: 700;
        }

    </style>

</head>

<body>

<div class="card">

    <div class="success">
        會員登入成功
    </div>

    <h1>
        B2BMarket 會員中心
    </h1>

    <div class="item">

        <div class="label">
            會員名稱
        </div>

        <div class="value">
            {{ auth('web')->user()->name }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            Email
        </div>

        <div class="value">
            {{ auth('web')->user()->email }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            UUID
        </div>

        <div class="value">
            {{ auth('web')->user()->uuid }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            帳號狀態
        </div>

        <div class="value">
            {{ auth('web')->user()->status }}
        </div>

    </div>

    @if (\Illuminate\Support\Facades\Route::has('forum.index'))
        <p><a href="{{ route('forum.index') }}">討論區</a></p>
    @endif
    @if (\Illuminate\Support\Facades\Route::has('member.notifications'))
        <p><a href="{{ route('member.notifications') }}">站內通知</a></p>
        <p><a href="{{ route('forum.member.subscriptions') }}">追蹤主題</a></p>
    @endif

    <form
        method="POST"
        action="{{ route('member.logout') }}"
    >

        @csrf

        <button
            class="logout-button"
            type="submit"
        >
            登出會員
        </button>

    </form>

</div>

</body>

</html>
