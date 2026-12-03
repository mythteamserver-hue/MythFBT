@extends('forum-core::layout')
@section('title', $profile['display_name'])
@section('head')<meta name="robots" content="noindex, nofollow">@endsection
@section('content')
@if($memberCard)<section class="panel"><h2 class="panel-title">會員名牌與狀態</h2><div class="panel-body">@include('community.author-card', ['card'=>$memberCard])</div></section>@endif
<section class="panel"><h1 class="panel-title">{{ $profile['display_name'] }}</h1><div class="panel-body">
@if($profile['has_avatar'])<img class="profile-avatar" src="{{ route('member.avatar', $profile['uuid']) }}" alt="{{ $profile['display_name'] }}的頭像">@endif
<p class="profile-bio">{{ $profile['bio'] }}</p>
</div></section>
<h2>公開主題</h2>
@include('forum-core::plugin-surfaces', ['surfaceHook' => \B2BMarket\ForumCore\Plugins\ForumHook::PublicProfile])
@if($threads)
<section class="panel"><ul class="panel-body">
@forelse($threads as $thread)<li><a href="{{ route('forum.thread', [$thread->board->slug, $thread->id, $thread->slug]) }}">{{ $thread->title }}</a></li>
@empty<li>目前沒有公開主題。</li>@endforelse
</ul></section>{{ $threads->links('pagination::bootstrap-5') }}
@endif
@endsection
