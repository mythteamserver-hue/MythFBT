<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\View\View;

class PublicationsController
{
    public function announcements(): View
    {
        return $this->index('ANNOUNCEMENT', '官方公告', 'announcements');
    }

    public function updates(): View
    {
        return $this->index('UPDATE', '系統更新', 'updates');
    }

    private function index(string $type, string $title, string $routeName): View
    {
        $threads = ForumThread::query()->publiclyVisible()->readableBy(app(ForumAccess::class))->where('thread_type', $type)
            ->with('board')->orderByDesc('is_pinned')->latest('published_at')->orderByDesc('id')->paginate(20);

        return view('forum-core::publications', compact('threads', 'title', 'routeName'));
    }
}
