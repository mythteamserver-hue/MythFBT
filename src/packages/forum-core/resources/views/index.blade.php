@extends('forum-core::layout')

@section('title', '討論區')

@section('content')
    <div class="crumb">{{ $forumAppearance['site_name'] }} ／ 討論區</div>
    <h1>討論區</h1>
    @php($boardColumns = \B2BMarket\ForumCore\ForumAppearance::boardColumns($forumAppearance))
    @php($boardIconViews = app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->views(\B2BMarket\ForumCore\Plugins\ForumHook::BoardIcon))
    @include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::ForumIndex])
    @if ($forumAppearance['welcome_text'] !== '')<div class="panel"><p class="panel-body">{{ $forumAppearance['welcome_text'] }}</p></div>@endif
    @if (empty($appearancePreview) && config('forum.write_routes') && $access->member() && !in_array('declared', $access->ageLevels(), true))
        <form method="post" action="{{ route('forum.member.age') }}">
            @csrf
            <label><span><input type="checkbox" name="adult" value="1" required> 我聲明已年滿 18 歲</span></label>
            <button>確認年齡聲明</button>
        </form>
    @endif
    @forelse ($categories as $category)
        <section class="panel" aria-labelledby="category-{{ $category->id }}">
            <h2 class="panel-title" id="category-{{ $category->id }}">{{ $category->name }}</h2>
            @if ($category->description)<p class="panel-description">{{ $category->description }}</p>@endif
            <div class="board-grid" data-board-columns="{{ $boardColumns }}" style="--board-columns:{{ $boardColumns }}" role="list">
                @foreach (($tree ?? app(\B2BMarket\ForumCore\ForumBoardTree::class))->ordered($category->boards, true) as $row)
                    @php($board = $row['board'])
                    <article class="board-card" data-board-card data-board-level="{{ $row['level'] }}" role="listitem">
                        @php($boardIconHtml = collect($boardIconViews)->map(fn($boardIconView) => view($boardIconView, ['board'=>$board])->render())->implode(''))
                        <div class="board-entry">
                            @if(trim($boardIconHtml) !== '')<a class="board-art-link" href="{{ route('forum.board', [$board->slug]) }}">{!! $boardIconHtml !!}</a>@endif
                            <div class="board-summary"><h3><a href="{{ route('forum.board', [$board->slug]) }}">{{ $board->name }}</a></h3>
                            @if($row['level'] > 0)<span class="tag">第 {{ $row['level'] }} 層子版面</span>@endif
                            @if ($board->is_read_only)<span class="tag">唯讀</span>@endif
                            @if (!$board->allowsImages())<span class="tag">18+</span>@endif
                            @if ($board->description)<p class="label">{{ $board->description }}</p>@endif
                            <p class="board-metadata"><span>{{ number_format($board->visible_threads_count) }} 主題</span><span>{{ $board->latest_visible_at ? '最新 '.\Illuminate\Support\Carbon::parse($board->latest_visible_at)->format('Y-m-d H:i') : '尚無主題' }}</span></p>
                            </div></div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p>目前沒有公開版面。</p>
    @endforelse
    {{ $categories->links('pagination::bootstrap-5') }}
@endsection
