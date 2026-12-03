@extends('forum-core::layout')

@section('title', $title)
@section('head')
    @include('forum-core::seo', ['seoTitle' => $title, 'canonical' => route($routeName, $threads->currentPage() > 1 ? ['page' => $threads->currentPage()] : []), 'description' => $title.'與最新站務資訊。'])
@endsection

@section('content')
    <div class="crumb"><a href="{{ route('forum.index') }}">討論區</a> ／ {{ $title }}</div>
    <h1>{{ $title }}</h1>
    <ul class="entries">
        @forelse ($threads as $thread)
            <li>
                <a href="{{ route('forum.thread', [$thread->board->slug, $thread->id, $thread->slug]) }}">{{ $thread->title }}</a>
                <span class="label">{{ $thread->published_at->toDateString() }}</span>
                @if ($thread->metadata['version'] ?? null)<span class="label">{{ $thread->metadata['version'] }}</span>@endif
            </li>
        @empty
            <li>目前沒有公開文章。</li>
        @endforelse
    </ul>
    {{ $threads->links('pagination::bootstrap-5') }}
@endsection
