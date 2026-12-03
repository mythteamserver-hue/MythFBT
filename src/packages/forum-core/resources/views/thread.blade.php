@extends('forum-core::layout')

@section('title', $thread->title)
@section('head')
    @if ($seo)
        @include('forum-core::seo', $seo)
    @else
        <meta name="robots" content="noindex, nofollow">
    @endif
@endsection

@section('content')
    @include('forum-core::board-breadcrumbs')
    <h1>{{ $thread->title }}</h1>
    <p class="label">回覆 {{ number_format($thread->posts_count) }} · 瀏覽 {{ number_format($thread->views_count) }}</p>
    @if ($thread->metadata['version'] ?? null)<p class="label">版本 {{ $thread->metadata['version'] }}</p>@endif
    @if ($thread->metadata['release_type'] ?? null)
        <p class="label">{{ ['FEATURE' => '新功能', 'FIX' => '修正', 'SECURITY' => '安全', 'MAINTENANCE' => '維護'][$thread->metadata['release_type']] ?? $thread->metadata['release_type'] }}</p>
    @endif
    @if ($sidebar)
        <aside aria-label="版面資訊">@foreach ($sidebar as $text)<p>{{ $text }}</p>@endforeach</aside>
    @endif
    @if ($thread->isLocked())<p class="label">此主題已鎖定。</p>@endif
    @if ($engagement !== null)
        @if ($engagement['subscribed'] || $access->can($board, 'subscribe'))
        <form method="post" action="{{ route('forum.member.subscription', $thread->id) }}">
            @csrf
            <button name="enabled" value="{{ $engagement['subscribed'] ? '0' : '1' }}">{{ $engagement['subscribed'] ? '取消追蹤' : '追蹤主題' }}</button>
        </form>
        @endif
        @include('forum-core::engagement', ['target' => [$thread->id], 'reactionKey' => 'thread:'.$thread->id, 'targetLabel' => '主題'])
    @endif
    @php($canWrite = config('forum.write_routes') && !$thread->isLocked() && $access->can($board, 'reply'))
    @php($canEdit = config('forum.write_routes') && !$thread->isLocked() && $access->can($board, 'edit'))
    @php($authorViews = app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->views(\B2BMarket\ForumCore\Plugins\ForumHook::ThreadAuthor))
    @foreach ($posts as $post)
        <article class="post-row" id="post-{{ $post->id }}">
            <aside class="post-meta" aria-label="貼文資訊">
                @php($pluginAuthor = collect($authorViews)->map(fn($authorView) => view($authorView, ['post'=>$post,'authorCards'=>$authorCards ?? []])->render())->implode(''))
                @if((string)$pluginAuthor !== ''){!! $pluginAuthor !!}@else<strong>{{ $post->admin_id ? '官方帳號' : '會員' }}</strong>@endif
                <span class="label">#{{ $posts->firstItem() + $loop->index }}</span>
            @if ($post->created_at)<time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('Y-m-d H:i') }}</time>@endif
            </aside>
            <div class="post-content">
            {!! app(\B2BMarket\ForumCore\ForumMarkdown::class)->render($post->content, $board->allowsImages()) !!}
            @if ($post->parent_id && $posts->contains('id', $post->parent_id))
                <a href="#post-{{ $post->parent_id }}">查看引用</a>
            @endif
            @if ($canEdit && $access->member()->owns($post->user_id, $post->admin_id))
                <details>
                    <summary>編輯或刪除</summary>
                    <form method="post" action="{{ route('forum.member.update', [$board->slug, $thread->id, $post->id]) }}">
                        @csrf
                        @method('PATCH')
                        @if ($post->id === $openingId)
                            <label>標題<input name="title" value="{{ $thread->title }}" maxlength="180" required></label>
                        @endif
                        @include('forum-core::editor', ['editorId' => 'edit-post-'.$post->id, 'editorLabel' => '內容', 'editorValue' => $post->content, 'editorPreview' => route('forum.member.preview', $board->slug), 'editorThread' => $thread->id, 'editorPost' => $post->id])
                        <button>儲存編輯</button>
                    </form>
                    <form method="post" action="{{ route('forum.member.delete', [$board->slug, $thread->id, $post->id]) }}">
                        @csrf
                        @method('DELETE')
                        <button>{{ $post->id === $openingId ? '刪除整個主題' : '刪除回覆' }}</button>
                    </form>
                </details>
            @endif
            @if ($engagement !== null)
                @include('forum-core::engagement', ['target' => [$thread->id, $post->id], 'reactionKey' => 'post:'.$post->id, 'targetLabel' => '貼文'])
            @endif
            </div>
        </article>
    @endforeach
    {{ $posts->links('pagination::bootstrap-5') }}
    @if ($canWrite)
        <section class="panel">
        <h2 class="panel-title">回覆主題</h2>
        <div class="panel-body">
        <form method="post" action="{{ route('forum.member.reply', [$board->slug, $thread->id]) }}">
            @csrf
            <label>引用<select name="parent_id">
                <option value="">無</option>
                @php($authorViews = app(\B2BMarket\ForumCore\Plugins\PluginViews::class)->views(\B2BMarket\ForumCore\Plugins\ForumHook::ThreadAuthor))
    @foreach ($posts as $post)<option value="{{ $post->id }}">第 {{ $posts->firstItem() + $loop->index }} 篇</option>@endforeach
            </select></label>
            @include('forum-core::editor', ['editorId' => 'reply-content', 'editorLabel' => '內容', 'editorValue' => old('content', ''), 'editorPreview' => route('forum.member.preview', $board->slug), 'editorThread' => $thread->id, 'editorPost' => null])
            <button>發表回覆</button>
        </form>
        </div></section>
    @endif
@endsection
