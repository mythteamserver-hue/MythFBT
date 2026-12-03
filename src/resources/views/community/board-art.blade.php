@if($board->allowsImages())
    @php($boardArt = \App\Services\Community\BoardArtwork::forBoard($board))
    <span class="forum-board-icon" data-board-art="{{ $boardArt['id'] }}">
        <img class="{{ $boardArt['asset'] === 'board-icons' ? 'forum-board-sprite' : 'forum-board-art' }}" data-forum-board-art
            src="{{ route(\B2BMarket\ForumCore\Plugins\PluginRoutes::name(\App\Services\Community\SecondaryBannerPlugin::ID,'public','board-art'),['asset'=>$boardArt['asset']]) }}"
            @if($boardArt['asset'] === 'board-icons') style="--art-column:{{ $boardArt['column'] }};--art-row:{{ $boardArt['row'] }}" width="900" height="900" @else width="250" height="85" @endif
            alt="{{ $board->name }}版塊圖牌" loading="lazy" decoding="async">
    </span>
@endif
