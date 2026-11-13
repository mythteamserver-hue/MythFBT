<!DOCTYPE html>
<html lang="zh-TW">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>B2BMarket 管理中心</title>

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
                    #120707,
                    #291010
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
                rgba(0, 0, 0, .35);
        }

        h1 {
            margin-top: 0;
        }

        .success {
            margin-bottom: 22px;
            padding: 12px 14px;
            border-radius: 8px;
            color: #991b1b;
            background: #fee2e2;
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
            background: #dc2626;

            font-size: 15px;
            font-weight: 700;
        }

    </style>

</head>

<body>

<div class="card">

    <div class="success">
        管理員登入成功
    </div>

    <h1>
        B2BMarket Admin
    </h1>

    <div class="item">

        <div class="label">
            管理員名稱
        </div>

        <div class="value">
            {{ auth('admin')->user()->name }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            Email
        </div>

        <div class="value">
            {{ auth('admin')->user()->email }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            Role
        </div>

        <div class="value">
            {{ auth('admin')->user()->role }}
        </div>

    </div>

    <div class="item">

        <div class="label">
            Status
        </div>

        <div class="value">
            {{ auth('admin')->user()->status }}
        </div>

    </div>

    @if (\Illuminate\Support\Facades\Route::has('forum.admin.index') && in_array(auth('admin')->user()->role, ['moderator', 'admin', 'super_admin'], true))
        <p><a href="{{ route('forum.admin.index') }}">論壇審核</a></p>
        @if (auth('admin')->user()->role === 'super_admin')
            <p><a href="{{ route('forum.admin.plugins.index') }}">插件管理</a></p>
        @endif
    @endif

    <form
        method="POST"
        action="{{ route('admin.logout') }}"
    >

        @csrf

        <button
            class="logout-button"
            type="submit"
        >
            登出管理員
        </button>

    </form>

</div>

</body>

</html>
