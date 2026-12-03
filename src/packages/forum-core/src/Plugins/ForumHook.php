<?php

namespace B2BMarket\ForumCore\Plugins;

enum ForumHook: string
{
    case PublicNavigation = 'site.navigation';
    case MemberNavigation = 'member.navigation';
    case MemberDashboard = 'member.dashboard.widgets';
    case ForumIndex = 'forum.index.widgets';
    case PublicProfile = 'member.profile.widgets';
    case AdminDashboard = 'admin.dashboard.widgets';
    case ThreadSidebar = 'forum.thread.sidebar';
    case AdminNavigation = 'forum.admin.navigation';
    case PageHeader = 'site.header.content';
    case ThreadAuthor = 'forum.thread.author';
    case BoardIcon = 'forum.board.icon';
    case AppearanceFields = 'forum.appearance.fields';
    case AppearanceScript = 'forum.appearance.script';
}
