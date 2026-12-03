@extends('forum-core::layout')
@section('title', '我的送審文章')
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
<h1>我的送審文章</h1>
<p>新內容核准前不會公開。修改已發布文章時，原文會保留至核准替換。</p>
@foreach($reviews as $review)
<section class="panel"><h2 class="panel-title">{{ $review->title ?? $review->thread_title }}</h2><div class="panel-body">
<p>{{ $review->board_name }} · {{ ['pending'=>'待審核','approved'=>'已核准','rejected'=>'退回修改','withdrawn'=>'已撤回'][$review->status] }}</p>
@if($review->reason)<p class="notice">處理說明：{{ $review->reason }}</p>@endif
@if($review->status !== 'approved')
<form method="post" action="{{ route('forum.member.submissions.update', $review->id) }}">@csrf @method('PATCH')
<input type="hidden" name="revision" value="{{ $review->revision }}">
@if($review->title !== null)<label>標題<input name="title" maxlength="180" required value="{{ $review->title }}"></label>@endif
@include('forum-core::editor', ['editorId' => 'submission-'.$review->id, 'editorLabel' => '正文', 'editorValue' => $review->content, 'editorPreview' => route('forum.member.submissions.preview', $review->id)])
<button>修改並重新送審</button>
</form>
@if($review->status === 'pending')
<form method="post" action="{{ route('forum.member.submissions.withdraw', $review->id) }}">@csrf @method('DELETE')<input type="hidden" name="revision" value="{{ $review->revision }}"><button>撤回送審</button></form>
@endif
@else<p>此版本已完成審核。</p>@endif
</div></section>
@endforeach
@if($reviews->isEmpty())<p class="notice">目前沒有送審紀錄。</p>@endif
{{ $reviews->links('pagination::bootstrap-5') }}
@endsection
