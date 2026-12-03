@extends('forum-core::admin-layout')
@section('title', '店鋪審核')
@section('content')
<h1>店鋪審核</h1>
<nav aria-label="店鋪狀態篩選">@foreach(['pending'=>'待審核店鋪','approved'=>'已公開','rejected'=>'未通過','suspended'=>'已停權','all'=>'全部'] as $value=>$label)<a href="{{ route('forum.extensions.b2bmarket.shop.admin.review', ['status'=>$value]) }}" @if($value===$status) aria-current="page" @endif>{{ $label }}</a>　@endforeach</nav>
@forelse($shops as $shop)
<section class="panel"><h2 class="panel-title">{{ $shop->shop_name }} <span class="tag">{{ \App\Services\Shop\ShopService::statusLabel($shop->status) }}</span></h2><div class="panel-body">
<p>申請會員：{{ $shop->user?->name }} ／ {{ $shop->user?->email }} ／ {{ $shop->user?->status }}</p>
<p>網址代稱：{{ $shop->shop_slug }}</p>
@if($shop->company_name)<p>公司：{{ $shop->company_name }}</p>@endif
<div class="post-content">{!! app(\B2BMarket\ForumCore\ForumMarkdown::class)->render($shop->description ?? '', false) !!}</div>
@if($shop->review_reason)<p>最近審核說明：{{ $shop->review_reason }}</p>@endif
@if(in_array($shop->status, ['pending','approved','suspended'], true))
<form method="post" action="{{ route('forum.extensions.b2bmarket.shop.admin.decide', ['shop'=>$shop->id]) }}">@csrf
<input type="hidden" name="revision" value="{{ $shop->revision }}">
<label>審核動作<select name="action">@if($shop->status==='approved')<option value="suspend">停權</option>@else<option value="approve">{{ $shop->status==='suspended' ? '恢復公開' : '核准公開' }}</option>@if($shop->status==='pending')<option value="reject">不予通過</option>@endif @endif</select></label>
<label>審核理由<input name="reason" required maxlength="1000"></label><button>儲存審核結果</button>
</form>@endif
</div></section>
@empty<p class="notice">此狀態沒有店鋪。</p>@endforelse
{{ $shops->links('pagination::bootstrap-5') }}
@endsection
