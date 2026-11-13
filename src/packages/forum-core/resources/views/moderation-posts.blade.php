@extends('forum-core::layout')

@section('title', $thread->title)

@section('content')
    @if (session('success'))<p role="status">{{ session('success') }}</p>@endif
    <a href="{{ route('forum.admin.index') }}">論壇審核</a>
    <h1>{{ $thread->title }}</h1>
    @foreach ($posts as $post)
        <article>
            <p>{{ $post->status }}</p>
            <pre>{{ $post->content }}</pre>
            @if (in_array($post->status, ['published', 'hidden'], true))
                <form method="post" action="{{ route('forum.admin.post', [$thread->id, $post->id]) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="action" value="{{ $post->status === 'hidden' ? 'restore' : 'hide' }}">
                    <label>理由<input name="reason" maxlength="1000" required></label>
                    <button>{{ $post->status === 'hidden' ? '恢復貼文' : '隱藏貼文' }}</button>
                </form>
            @endif
        </article>
    @endforeach
    {{ $posts->links('pagination::bootstrap-5') }}
@endsection
