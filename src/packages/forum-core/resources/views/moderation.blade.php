@extends('forum-core::admin-layout')

@section('title', '論壇審核')

@section('content')
    <h1>論壇審核</h1>
    <p><a href="{{ route('forum.admin.reports') }}">論壇檢舉（{{ $openReports }} 件待處理）</a></p>
    @if ($actor->role !== \B2BMarket\ForumCore\Identity\ForumRole::Moderator)
        <a href="{{ route('forum.admin.publish') }}">發布官方文章</a>
    @endif
    @if ($actor->role === \B2BMarket\ForumCore\Identity\ForumRole::SuperAdmin)
        <a href="{{ route('forum.admin.plugins.index') }}">插件管理</a>
    @endif
    @foreach ($pluginLinks as $id => $label)
        <p><a href="{{ route('forum.plugins.page', explode('/', $id)) }}">{{ $label }}</a></p>
    @endforeach
    @if ($actor->role !== \B2BMarket\ForumCore\Identity\ForumRole::Moderator)
        <details class="panel">
        <summary class="panel-title">版面年齡限制</summary>
        <div class="panel-body">
        @foreach ($boards as $board)
            <form class="admin-board-form" method="post" action="{{ route('forum.admin.board', $board->id) }}">
                @csrf
                @method('PATCH')
                <strong>{{ $board->name }}</strong>
                <label>存取條件<select name="age_requirement">
                    <option value="none" @selected($board->age_requirement === 'none')>無年齡限制</option>
                    <option value="declared" @selected($board->age_requirement === 'declared')>已聲明年滿 18 歲</option>
                    <option value="verified" @selected($board->age_requirement === 'verified')>已驗證年滿 18 歲</option>
                </select></label>
                <label>理由<input name="reason" maxlength="1000" required></label>
                <button>更新年齡限制</button>
            </form>
        @endforeach
        </div></details>
    @endif
    <h2>主題</h2>
    @foreach ($threads as $thread)
        <article>
            <h3><a href="{{ route('forum.admin.show', $thread->id) }}">{{ $thread->title }}</a></h3>
            <p>{{ $thread->board->name }} · {{ $thread->status }} @if($thread->is_pinned) · 置頂 @endif @if($thread->isLocked()) · 鎖定 @endif</p>
            <details><summary>管理此主題</summary>
            <form method="post" action="{{ route('forum.admin.thread', $thread->id) }}">
                @csrf
                @method('PATCH')
                <label>操作<select name="action">
                    <option value="{{ $thread->is_pinned ? 'unpin' : 'pin' }}">{{ $thread->is_pinned ? '取消置頂' : '置頂' }}</option>
                    <option value="{{ $thread->isLocked() ? 'unlock' : 'lock' }}">{{ $thread->isLocked() ? '解除鎖定' : '鎖定' }}</option>
                    @if ($thread->status === 'hidden')<option value="restore">恢復主題</option>
                    @elseif (in_array($thread->status, ['published', 'locked'], true))<option value="hide">隱藏主題</option>@endif
                    <option value="move">移動版面</option>
                </select></label>
                <label>移動目的版面<select name="board_id">
                    <option value="">選擇版面</option>
                    @foreach ($boards as $board)<option value="{{ $board->id }}">{{ $board->name }}</option>@endforeach
                </select></label>
                <label>理由<input name="reason" maxlength="1000" required></label>
                <button>執行審核</button>
            </form>
            </details>
        </article>
    @endforeach
    {{ $threads->links('pagination::bootstrap-5') }}
@endsection
