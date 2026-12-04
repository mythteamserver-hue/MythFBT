@if($board->allowsImages())
    @php($boardArt = \App\Services\Community\BoardArtwork::forBoard($board))
    <span class="forum-board-plaque" data-board-art="{{ $boardArt['id'] }}">
        <img class="forum-board-art" data-forum-board-art
            src="{{ route(\B2BMarket\ForumCore\Plugins\PluginRoutes::name(\App\Services\Community\SecondaryBannerPlugin::ID,'public','board-art'),['asset'=>$boardArt['asset']]) }}"
            width="250" height="85"
            alt="{{ $board->name }}版塊圖牌" loading="lazy" decoding="async">
    </span>
@endif
