<!doctype html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')｜論壇</title>
    @yield('head')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f6f9; color: #172638; font-family: "Source Sans 3", "Microsoft JhengHei", sans-serif; line-height: 1.65; }
        main, nav { width: min(58rem, calc(100% - 2rem)); margin: auto; }
        header { background: #16283c; padding: .8rem 0; }
        header a { color: #fff; font-weight: bold; margin-right: .75rem; }
        main { padding: 1.5rem 0 3rem; }
        h1, h2, h3 { line-height: 1.35; }
        a { color: #15569b; }
        .entries { padding: 0; list-style: none; }
        .entries li, article { background: #fff; border: 1px solid #d7e0e9; margin: .7rem 0; padding: 1rem; border-radius: .45rem; overflow-wrap: anywhere; }
        .entries p, article p { margin: .4rem 0; }
        article img { max-width: 100%; height: auto; }
        article pre { overflow: auto; background: #edf1f5; padding: .75rem; }
        .label { color: #455c70; margin-right: .5rem; font-size: .9rem; }
        main nav { width: 100%; }
        form { display: grid; gap: .65rem; margin: 1rem 0; max-width: 38rem; }
        label { display: grid; gap: .25rem; }
        input, textarea, select, button { font: inherit; }
        textarea { min-height: 6rem; }
        button { justify-self: start; padding: .3rem .8rem; cursor: pointer; }
    </style>
</head>
<body>
<header><nav aria-label="網站導覽">
    @section('navigation')
        <a href="{{ route('forum.index') }}">討論區</a>
        <a href="{{ route('forum.search') }}">搜尋</a>
    @show
</nav></header>
<main>
    @if (isset($errors) && $errors->any())
        <ul role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    @if (session('success'))<p role="status">{{ session('success') }}</p>@endif
    @yield('content')
</main>
</body>
</html>
