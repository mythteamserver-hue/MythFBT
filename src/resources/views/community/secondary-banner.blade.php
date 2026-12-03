@include('community.art-styles')
@php
    $bannerScope=$forumAppearance['secondary_banner_scope'];
    $bannerVisible=!empty($appearancePreview) || $bannerScope==='all' || ($bannerScope==='index' ? request()->routeIs('forum.index') : request()->routeIs('forum.index','forum.board','forum.thread'));
@endphp
@if($forumAppearance['secondary_banner_enabled'] && $forumAppearance['secondary_banner_image'] && $bannerVisible)
@php($bannerSource=!empty($appearancePreview) ? app(\App\Services\Community\ForumBanner::class)->previewSource($forumAppearance['secondary_banner_image'],app(\B2BMarket\ForumCore\Identity\ForumAccess::class)->requireModerator()) : route('forum.appearance.banner',['image'=>$forumAppearance['secondary_banner_image']]))
<section class="forum-secondary-banner wrap" data-forum-secondary-banner aria-label="論壇二級橫幅" style="--secondary-banner-height:{{ $forumAppearance['secondary_banner_height'] }}px;--secondary-banner-mobile-height:{{ $forumAppearance['secondary_banner_mobile_height'] }}px;--secondary-banner-fit:{{ $forumAppearance['secondary_banner_fit'] }}">
@if($forumAppearance['secondary_banner_link'])<a href="{{ $forumAppearance['secondary_banner_link'] }}" target="_blank" rel="noopener noreferrer">@endif
<img src="{{ $bannerSource }}" alt="{{ $forumAppearance['secondary_banner_alt'] ?: '論壇二級橫幅' }}" decoding="async">
@if($forumAppearance['secondary_banner_link'])</a>@endif
</section>
@endif
