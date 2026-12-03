@extends('forum-core::admin-layout')
@section('title', '文章送審')
@section('content')
<h1>文章送審</h1>
<p>僅列出明確送審的內容。草稿不會自動進入此佇列。</p>
@foreach($reviews as $review)
<section class="panel">
<h2 class="panel-title">{{ $review->title ?? $review->thread_title }} <small>／{{ $review->board_name }}</small></h2>
<div class="panel-body">
<p>{{ ['thread'=>'新主題','reply'=>'新回覆','edit'=>'修改文章'][$review->kind] }} · 會員 #{{ $review->user_id }} · {{ $review->updated_at }}</p>
<pre class="review-source">{{ $review->content }}</pre>
<form method="post" action="{{ route('forum.admin.reviews.resolve', $review->id) }}">@csrf @method('PATCH')
<input type="hidden" name="revision" value="{{ $review->revision }}">
<label>處理結果<select name="action"><option value="approve">核准公開</option><option value="reject">退回修改</option></select></label>
<label>理由<input name="reason" maxlength="1000" required></label><button>確認審核</button>
</form></div></section>
@endforeach
@if($reviews->isEmpty())<p class="notice">目前沒有待審核文章。</p>@endif
{{ $reviews->links('pagination::bootstrap-5') }}
@if($actor->role !== \B2BMarket\ForumCore\Identity\ForumRole::Moderator)
<details class="panel"><summary class="panel-title">版面送審設定</summary><div class="panel-body">
@foreach($boards as $board)
<form class="admin-board-form" method="post" action="{{ route('forum.admin.reviews.board', $board->id) }}">@csrf @method('PATCH')
<strong>{{ $board->name }}</strong>
<label>會員內容<select name="requires_review"><option value="0" @selected(!$board->requires_review)>直接發布</option><option value="1" @selected($board->requires_review)>先送審再公開</option></select></label>
<label>理由<input name="reason" maxlength="1000" required></label><button>儲存</button>
</form>
@endforeach
</div></details>
@endif
@endsection
