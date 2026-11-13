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
    <a href="{{ route('forum.board', [$board->slug]) }}">{{ $board->name }}</a>
    <h1>{{ $thread->title }}</h1>
    @if ($thread->metadata['version'] ?? null)<p class="label">版本 {{ $thread->metadata['version'] }}</p>@endif
    @if ($thread->metadata['release_type'] ?? null)
        <p class="label">{{ ['FEATURE' => '新功能', 'FIX' => '修正', 'SECURITY' => '安全', 'MAINTENANCE' => '維護'][$thread->metadata['release_type']] ?? $thread->metadata['release_type'] }}</p>
    @endif
    @if ($sidebar)
        <aside aria-label="版面資訊">@foreach ($sidebar as $text)<p>{{ $text }}</p>@endforeach</aside>
    @endif
    @if ($thread->isLocked())<p class="label">此主題已鎖定。</p>@endif
    @if ($engagement !== null)
        <form method="post" action="{{ route('forum.member.subscription', $thread->id) }}">
            @csrf
            <button name="enabled" value="{{ $engagement['subscribed'] ? '0' : '1' }}">{{ $engagement['subscribed'] ? '取消追蹤' : '追蹤主題' }}</button>
        </form>
        @include('forum-core::engagement', ['target' => [$thread->id], 'reactionKey' => 'thread:'.$thread->id, 'targetLabel' => '主題'])
    @endif
    @php($canWrite = config('forum.write_routes') && !$thread->isLocked() && $access->canWrite($board))
    @foreach ($posts as $post)
        <article id="post-{{ $post->id }}">
            @if ($post->created_at)<time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('Y-m-d H:i') }}</time>@endif
            {!! \Illuminate\Support\Str::markdown($post->content, [
                'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20,
            ], $board->age_requirement === 'none' ? [] : [new \B2BMarket\ForumCore\ForumTextOnlyMarkdown]) !!}
            @if ($post->parent_id && $posts->contains('id', $post->parent_id))
                <a href="#post-{{ $post->parent_id }}">查看引用</a>
            @endif
            @if ($canWrite && $access->member()->owns($post->user_id, $post->admin_id))
                <details>
                    <summary>編輯或刪除</summary>
                    <form method="post" action="{{ route('forum.member.update', [$board->slug, $thread->id, $post->id]) }}">
                        @csrf
                        @method('PATCH')
                        @if ($post->id === $openingId)
                            <label>標題<input name="title" value="{{ $thread->title }}" maxlength="180" required></label>
                        @endif
                        <label>內容<textarea name="content" maxlength="20000" required>{{ $post->content }}</textarea></label>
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
        </article>
    @endforeach
    {{ $posts->links('pagination::bootstrap-5') }}
    @if ($canWrite)
        <h2>回覆主題</h2>
        <form method="post" action="{{ route('forum.member.reply', [$board->slug, $thread->id]) }}">
            @csrf
            <label>引用<select name="parent_id">
                <option value="">無</option>
                @foreach ($posts as $post)<option value="{{ $post->id }}">第 {{ $posts->firstItem() + $loop->index }} 篇</option>@endforeach
            </select></label>
            <label>內容（Markdown）<textarea name="content" maxlength="20000" required>{{ old('content') }}</textarea></label>
            <button>發表回覆</button>
        </form>
    @endif
@endsection
