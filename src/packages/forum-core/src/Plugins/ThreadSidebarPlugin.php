<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Models\ForumThread;

interface ThreadSidebarPlugin extends ForumPlugin
{
    public function sidebar(ForumThread $thread, array $settings): ?string;
}
