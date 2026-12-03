<?php

use App\Services\Community\MemberCardsPlugin;
use App\Services\Community\SecondaryBannerPlugin;
use App\Services\Shop\ShopPlugin;

return [
    'plugins' => [ShopPlugin::class, MemberCardsPlugin::class, SecondaryBannerPlugin::class],
    'board_icon_presets' => [
        'official-announcement' => '官方公告圖牌', 'updates' => '系統更新齒輪',
        'marketplace' => '商城與寶箱', 'second-hand' => '交易握手',
        'proxy' => '包裹與指南針', 'services' => '工具與服務鈴',
        'issues' => '盾牌與放大鏡', 'suggestions' => '靈感水晶燈',
        'guides' => '教學書與羽筆', 'general' => '交流對話框',
    ],
    'member_status_column' => 'status',
    'public_routes' => env('FORUM_ENABLED', true),
    'write_routes' => env('FORUM_ENABLED', true),
    'tables' => [
        'members' => 'users',
        'administrators' => 'admins',
        'listings' => 'listings',
    ],
];
