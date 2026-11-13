@extends('forum-core::layout')
@section('title', '站內通知')

@section('content')
    <h1>站內通知</h1>
    <ul class="entries">
        @forelse ($notifications as $notice)
            @php($thread = $threads[$notice->data['thread_id']])
            <li>
                <a href="{{ route('forum.thread', [$thread->board->slug, $thread->id, $thread->slug]) }}">{{ $thread->title }}</a>
                <span class="label">有新回覆</span>
                @if (!$notice->read_at)
                    <form method="post" action="{{ route('member.notifications.read', $notice->id) }}">
                        @csrf
                        <button>標為已讀</button>
                    </form>
                @endif
            </li>
        @empty
            <li>此頁沒有可查看的通知。</li>
        @endforelse
    </ul>
    {{ $notifications->links('pagination::simple-bootstrap-5') }}
@endsection
