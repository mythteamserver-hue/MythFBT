@extends('forum-core::layout')
@section('title', $item->title)
@section('content')
<div class="crumb"><a href="{{ route('forum.extensions.b2bmarket.shop.public.index') }}">店鋪目錄</a> ／ <a href="{{ route('forum.extensions.b2bmarket.shop.public.show', ['slug'=>$shop->shop_slug]) }}">{{ $shop->shop_name }}</a></div>
<h1>{{ $item->title }}</h1>
<section class="panel"><h2 class="panel-title">{{ $item->currency }} {{ number_format((float)$item->price, 2) }}</h2><div class="panel-body">
@foreach($item->images as $image)<img loading="lazy" style="max-width:100%;height:auto" alt="{{ $image->alt_text ?? $item->title }}" src="{{ route('forum.extensions.b2bmarket.shop.public.image', ['slug'=>$shop->shop_slug,'listing'=>$item->id,'image'=>$image->id]) }}">@endforeach
<div class="post-content">{!! $description !!}</div>
</div></section>
@endsection
