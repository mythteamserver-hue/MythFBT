@extends('forum-core::layout')

@section('title', '討論區')

@section('content')
    <h1>討論區</h1>
    @if (config('forum.write_routes') && $access->member() && !in_array('declared', $access->ageLevels(), true))
        <form method="post" action="{{ route('forum.member.age') }}">
            @csrf
            <label><span><input type="checkbox" name="adult" value="1" required> 我聲明已年滿 18 歲</span></label>
            <button>確認年齡聲明</button>
        </form>
    @endif
    @forelse ($categories as $category)
        <section aria-labelledby="category-{{ $category->id }}">
            <h2 id="category-{{ $category->id }}">{{ $category->name }}</h2>
            @if ($category->description)<p>{{ $category->description }}</p>@endif
            <ul class="entries">
                @foreach ($category->boards as $board)
                    <li>
                        <a href="{{ route('forum.board', [$board->slug]) }}">{{ $board->name }}</a>
                        @if ($board->description)<p>{{ $board->description }}</p>@endif
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <p>目前沒有公開版面。</p>
    @endforelse
    {{ $categories->links('pagination::bootstrap-5') }}
@endsection
