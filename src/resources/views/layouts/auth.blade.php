<!DOCTYPE html>
<html lang="zh-TW">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        @yield('title', 'B2BMarket')
    </title>

    <link
        rel="stylesheet"
        href="/css/b2b-auth.css"
    >

</head>

<body>

<div class="auth-page @yield('theme')">

    <div class="auth-decoration"></div>

    <div class="auth-wrapper">

        <main class="auth-card">

            @yield('content')

        </main>

    </div>

</div>

</body>

</html>
