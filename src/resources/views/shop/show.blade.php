@extends('forum-core::layout')
@section('title', $shop->shop_name)
@section('content')
<div class="crumb"><a href="{{ route('forum.extensions.b2bmarket.shop.public.index') }}">店鋪目錄</a> ／ {{ $shop->shop_name }}</div>
<h1>{{ $shop->shop_name }}</h1>
<section class="panel"><h2 class="panel-title">店鋪介紹</h2><div class="panel-body post-content">{!! $description !!}</div></section>
<section class="panel"><h2 class="panel-title">公開商品</h2>
<table class="forum-table"><thead><tr><th scope="col">商品</th><th scope="col">價格</th></tr></thead><tbody>
@forelse($listings as $item)<tr><td>
@if($item->coverImage)<img loading="lazy" width="72" height="72" style="object-fit:cover" alt="{{ $item->coverImage->alt_text ?? $item->title }}" src="{{ route('forum.extensions.b2bmarket.shop.public.image', ['slug'=>$shop->shop_slug,'listing'=>$item->id,'image'=>$item->coverImage->id]) }}">@endif
<a href="{{ route('forum.extensions.b2bmarket.shop.public.item', ['slug'=>$shop->shop_slug,'listing'=>$item->id]) }}">{{ $item->title }}</a></td><td>{{ $item->currency }} {{ number_format((float)$item->price, 2) }}</td></tr>
@empty<tr><td colspan="2">尚無公開商品。</td></tr>@endforelse
</tbody></table></section>
{{ $listings->links('pagination::bootstrap-5') }}
@endsection
