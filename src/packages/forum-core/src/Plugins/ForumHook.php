<?php

namespace B2BMarket\ForumCore\Plugins;

enum ForumHook: string
{
    case ThreadSidebar = 'forum.thread.sidebar';
    case AdminNavigation = 'forum.admin.navigation';
}
