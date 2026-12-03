@extends('forum-core::layout')
@section('title', '店鋪目錄')
@section('content')
<div class="crumb">社群 ／ 店鋪目錄</div>
<h1>店鋪目錄</h1>
<section class="panel"><h2 class="panel-title">社群店鋪</h2>
<table class="forum-table"><thead><tr><th scope="col">店鋪</th><th scope="col" class="hide-mobile">加入時間</th></tr></thead><tbody>
@forelse($shops as $shop)<tr><td><a href="{{ route('forum.extensions.b2bmarket.shop.public.show', ['slug'=>$shop->shop_slug]) }}">{{ $shop->shop_name }}</a></td><td class="hide-mobile">{{ $shop->created_at->format('Y-m-d') }}</td></tr>
@empty<tr><td colspan="2">目前沒有公開店鋪。</td></tr>@endforelse
</tbody></table></section>
{{ $shops->links('pagination::bootstrap-5') }}
@endsection
