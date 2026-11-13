<?php

namespace B2BMarket\ForumBoardRules;

use B2BMarket\ForumCore\Models\ForumThread;
use B2BMarket\ForumCore\Plugins\AdminNavigationPlugin;
use B2BMarket\ForumCore\Plugins\ConfigurablePlugin;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\ThreadSidebarPlugin;

final class BoardRulesPlugin implements AdminNavigationPlugin, ConfigurablePlugin, ThreadSidebarPlugin
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('b2bmarket/board-rules', '1.0.0', '^0.1', [ForumHook::ThreadSidebar, ForumHook::AdminNavigation]);
    }

    public function fields(): array
    {
        return [
            'board_slug' => ['label' => '版面 slug', 'rules' => ['required', 'string', 'max:140']],
            'message' => ['label' => '版規提示', 'rules' => ['required', 'string', 'max:1000']],
        ];
    }

    public function sidebar(ForumThread $thread, array $settings): ?string
    {
        return $thread->board->slug === ($settings['board_slug'] ?? null) ? ($settings['message'] ?? null) : null;
    }

    public function page(array $settings): string
    {
        return '版規提示會在對應的討論主題頁顯示。';
    }

    public function navigationLabel(array $settings): ?string
    {
        return '版規提示插件';
    }
}
