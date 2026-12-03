@extends('forum-core::layout')

@section('title', 'B2BMarket')
@section('search-strip', '')
@section('head')
    @include('forum-core::seo', ['seoTitle' => 'B2BMarket', 'canonical' => route('home'), 'description' => '瀏覽商城商品、官方公告與社群討論。'])
    <style>
        header nav { display: flex; flex-wrap: wrap; gap: 1rem; }
        .portal-hero { padding: 2rem 0 1rem; }
        .portal-hero h1 { font-size: clamp(2.25rem, 6vw, 4rem); margin: 0 0 .5rem; }
        .portal-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); gap: 1rem; }
        .portal-grid section { background: white; border: 1px solid #d7e0e9; border-radius: .6rem; padding: 1rem 1.25rem; }
        .portal-grid h2 { font-size: 1.25rem; margin: 0 0 .65rem; }
        .portal-grid ul { margin: .4rem 0; padding-left: 1.25rem; }
        .portal-grid li + li { margin-top: .45rem; }
        .portal-status { background: #fff6db; padding: .75rem 1rem; margin-bottom: 1rem; border-radius: .4rem; }
        .portal-stats { color: #455c70; margin-bottom: 1.5rem; }
    </style>
@endsection

@section('navigation')
    @if ($forumEnabled)
        <a href="{{ route('forum.index') }}">討論區</a>
        <a href="{{ route('announcements') }}">公告</a>
        <a href="{{ route('updates') }}">更新</a>
    @endif
    <a href="{{ auth('web')->check() ? route('member.dashboard') : route('member.login') }}">會員中心</a>
@endsection

@section('content')
    <section class="portal-hero">
        <h1>B2BMarket</h1>
        @if ($forumEnabled)
            <form method="get" action="{{ route('forum.search') }}">
                <label>搜尋論壇<input type="search" name="q" maxlength="120" required></label>
                <button>搜尋</button>
            </form>
        @endif
        <p class="portal-stats">有效會員 {{ number_format($memberCount) }} · 公開商品 {{ number_format($listingCount) }}@if ($forumEnabled) · 公開主題 {{ number_format($threadCount) }}@endif</p>
    </section>

    @if (!empty($maintenance))
        <div class="portal-status">
            維護公告
            <a href="{{ route('forum.thread', [$maintenance['board']['slug'], $maintenance['id'], $maintenance['slug']]) }}">{{ $maintenance['title'] }}</a>
        </div>
    @endif

    <div class="portal-grid">
        @if ($forumEnabled)
            @foreach ([
                ['官方公告', $announcements, 'announcements'],
                ['系統更新', $updates, 'updates'],
                ['熱門討論', $hotThreads, 'forum.index'],
                ['最新討論', $latestThreads, 'forum.index'],
            ] as [$heading, $threads, $destination])
                <section>
                    <h2><a href="{{ route($destination) }}">{{ $heading }}</a></h2>
                    <ul>
                        @forelse ($threads as $thread)
                            <li><a href="{{ route('forum.thread', [$thread['board']['slug'], $thread['id'], $thread['slug']]) }}">{{ $thread['title'] }}</a>
                                @if ($thread['metadata']['version'] ?? null)<span class="label">{{ $thread['metadata']['version'] }}</span>@endif
                            </li>
                        @empty
                            <li>目前沒有公開文章。</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        @endif

        @foreach ([['精選商品', $featured], ['最新商品', $latestListings]] as [$heading, $listings])
            <section>
                <h2>{{ $heading }}</h2>
                <ul>
                    @forelse ($listings as $listing)
                        <li>{{ $listing['title'] }} <span class="label">{{ $listing['currency'] }} {{ number_format((float) $listing['price'], 2) }}</span></li>
                    @empty
                        <li>目前沒有商品。</li>
                    @endforelse
                </ul>
            </section>
        @endforeach

        <section>
            <h2>熱門商品分類</h2>
            <ul>
                @forelse ($categories as $category)
                    <li>{{ $category['name'] }} <span class="label">{{ $category['public_listings_count'] }} 件</span></li>
                @empty
                    <li>目前沒有商品分類。</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
