@extends('forum-core::layout')

@section('title', $board->name)

@section('content')
    <h1>{{ $board->name }}</h1>
    @if ($board->description)<p>{{ $board->description }}</p>@endif
    <ul class="entries">
        @forelse ($threads as $thread)
            <li>
                @if ($thread->is_pinned)<span class="label">置頂</span>@endif
                <a href="{{ route('forum.thread', [$board->slug, $thread->id, $thread->slug]) }}">{{ $thread->title }}</a>
            </li>
        @empty
            <li>目前沒有公開主題。</li>
        @endforelse
    </ul>
    {{ $threads->links('pagination::bootstrap-5') }}
    @if (config('forum.write_routes') && $access->canWrite($board))
        <h2>發表主題</h2>
        <form method="post" action="{{ route('forum.member.create', $board->slug) }}">
            @csrf
            <label>標題<input name="title" value="{{ old('title') }}" maxlength="180" required></label>
            <label>正文（Markdown）<textarea name="content" maxlength="20000" required>{{ old('content') }}</textarea></label>
            <button>發表主題</button>
        </form>
    @endif
@endsection
