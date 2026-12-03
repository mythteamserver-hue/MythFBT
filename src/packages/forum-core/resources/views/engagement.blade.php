@if ($access->can($board, 'react') || $access->can($board, 'report'))
<details>
    <summary>{{ $targetLabel }}反應與檢舉</summary>
    @if ($access->can($board, 'react'))
    @foreach (\B2BMarket\ForumCore\Http\ForumEngagementController::REACTIONS as $value => $label)
        @php($selected = ($engagement['reactions'][$reactionKey] ?? collect())->contains('reaction_type', $value))
        <form method="post" action="{{ route('forum.member.reaction', $target) }}">
            @csrf
            <input type="hidden" name="reaction" value="{{ $value }}">
            <button name="enabled" value="{{ $selected ? '0' : '1' }}" aria-pressed="{{ $selected ? 'true' : 'false' }}">{{ $label }}</button>
        </form>
    @endforeach
    @endif
    @if ($access->can($board, 'report'))
    <form method="post" action="{{ route('forum.member.report', $target) }}">
        @csrf
        <label>檢舉理由<input name="reason" maxlength="1000" required></label>
        <button>送出檢舉</button>
    </form>
    @endif
</details>
@endif
