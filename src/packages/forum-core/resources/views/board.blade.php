@extends('forum-core::layout')

@section('title', $board->name)

@section('content')
    @include('forum-core::board-breadcrumbs')
    <h1>{{ $board->name }}</h1>
    @if ($board->description)<p>{{ $board->description }}</p>@endif
    @if ($children->isNotEmpty())
        @php($childIconViews = app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->views(\B2BMarket\ForumCore\Plugins\ForumHook::BoardIcon))
        <section class="panel"><h2 class="panel-title">子版面</h2><div class="subboards subboards-{{ $board->children_layout }}" data-subboard-columns="{{ \B2BMarket\ForumCore\ForumAppearance::boardColumns($forumAppearance ?? app(\B2BMarket\ForumCore\ForumAppearance::class)->current()) }}">
        @foreach($children as $child)<article><div class="board-entry" style="display:flex;gap:12px;align-items:flex-start">
        @php($childIconHtml = collect($childIconViews)->map(fn($childIconView) => view($childIconView, ['board'=>$child])->render())->implode(''))
        @if(trim($childIconHtml) !== '')<a class="board-art-link" href="{{ route('forum.board', $child->slug) }}">{!! $childIconHtml !!}</a>@endif
        <div class="board-summary"><h3><a href="{{ route('forum.board', $child->slug) }}">{{ $child->name }}</a></h3>
        @if($child->description)<p>{{ $child->description }}</p>@endif
        <p class="label">主題 {{ number_format($child->visible_threads_count) }} @if(!$child->allowsImages()) · 18+ @endif</p></div></div></article>@endforeach
        </div></section>
    @endif
    @if (config('forum.write_routes') && $access->canWrite($board))
        <p><a class="button-link" href="#new-thread">發表主題</a></p>
    @endif
    <section class="panel" aria-label="主題列表">
    <table class="forum-table">
        <thead><tr><th scope="col">主題</th><th scope="col" class="metric">回覆</th><th scope="col" class="metric hide-mobile">瀏覽</th><th scope="col" class="hide-mobile latest-column">最後活動</th></tr></thead>
        <tbody>
        @forelse ($threads as $thread)
            <tr><td>
                @if ($thread->is_pinned)<span class="tag">置頂</span>@endif
                @if ($thread->isLocked())<span class="tag">鎖定</span>@endif
                <a href="{{ route('forum.thread', [$board->slug, $thread->id, $thread->slug]) }}">{{ $thread->title }}</a>
                <p class="label">{{ $thread->published_at?->format('Y-m-d') }}</p>
            </td><td class="metric">{{ number_format($thread->posts_count) }}</td><td class="metric hide-mobile">{{ number_format($thread->views_count) }}</td><td class="label hide-mobile latest-column">{{ ($thread->last_post_at ?? $thread->published_at)?->format('Y-m-d H:i') }}</td></tr>
        @empty
            <tr><td colspan="4">目前沒有公開主題。</td></tr>
        @endforelse
        </tbody>
    </table>
    </section>
    {{ $threads->links('pagination::bootstrap-5') }}
    @if (config('forum.write_routes') && $access->canWrite($board))
        <section class="panel" id="new-thread">
        <h2 class="panel-title">發表主題</h2>
        <div class="panel-body">
        @if ($board->requires_review)<p class="notice">此版面採送審制，新主題、回覆及修改須經審核後公開。</p>@endif
        <form method="post" action="{{ route('forum.member.create', $board->slug) }}">
            @csrf
            <label>標題<input name="title" value="{{ old('title') }}" maxlength="180" required></label>
            @include('forum-core::editor', ['editorId' => 'new-thread-content', 'editorLabel' => '正文', 'editorValue' => old('content', ''), 'editorPreview' => route('forum.member.preview', $board->slug)])
            <button>發表主題</button>
        </form>
        </div></section>
    @endif
@endsection
