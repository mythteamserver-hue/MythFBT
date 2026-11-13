<ul class="entries">
    @forelse ($threads as $entry)
        <li>
            <a href="{{ route('forum.thread', [$entry->board->slug, $entry->id, $entry->slug]) }}">{{ $entry->title }}</a>
            @if ($allowUnsubscribe ?? false)
                <form method="post" action="{{ route('forum.member.subscription', $entry->id) }}">
                    @csrf
                    <button name="enabled" value="0">取消追蹤</button>
                </form>
            @endif
        </li>
    @empty
        <li>目前沒有符合的主題。</li>
    @endforelse
</ul>
{{ $threads->links('pagination::simple-bootstrap-5') }}
