@extends('forum-core::layout')
@section('title', '我的店鋪')
@section('content')
<div class="crumb"><a href="{{ route('member.dashboard') }}">會員中心</a> ／ 我的店鋪</div>
<h1>我的店鋪</h1>
@if($shop)<p class="notice">狀態：{{ \App\Services\Shop\ShopService::statusLabel($shop->status) }}。修改店鋪資料後會重新送審，審核期間暫停公開。</p>
@if($shop->review_reason)<p>最近審核說明：{{ $shop->review_reason }}</p>@endif
@if($shop->status==='approved')<p><a href="{{ route('forum.extensions.b2bmarket.shop.public.show', ['slug'=>$shop->shop_slug]) }}">查看公開店鋪</a></p>@endif
@endif
@if($shop?->status==='suspended')<p class="notice">店鋪已停權，請聯絡管理員處理。</p>@else
<section class="panel"><h2 class="panel-title">{{ $shop ? '編輯店鋪' : '申請店鋪' }}</h2><div class="panel-body">
<form method="post" action="{{ route('forum.extensions.b2bmarket.shop.member.manage') }}">@csrf
<input type="hidden" name="revision" value="{{ $shop?->revision ?? 0 }}">
<label>店鋪名稱<input name="shop_name" value="{{ old('shop_name', $shop?->shop_name) }}" required maxlength="100"></label>
@if(!$shop)<label>店鋪網址代稱<input name="shop_slug" value="{{ old('shop_slug') }}" required maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" aria-describedby="shop-slug-help"></label><p id="shop-slug-help">使用小寫英文字、數字與連字號，建立後固定不變。</p>@else<p>店鋪網址代稱：{{ $shop->shop_slug }}</p>@endif
@include('forum-core::editor', ['editorId'=>'shop-description','editorLabel'=>'店鋪介紹','editorValue'=>$shop?->description ?? '', 'editorPreview'=>route('forum.extensions.b2bmarket.shop.member.preview')])
<button>送出審核</button>
</form></div></section>
@endif
@if(\Illuminate\Support\Facades\Route::has('member.listings.index'))<p><a href="{{ route('member.listings.index') }}">管理我的商品</a></p>@endif
@endsection
