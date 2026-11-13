<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use B2BMarket\ForumCore\Plugins\ThreadSidebarPlugin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PublicForumController
{
    public function index(ForumAccess $access): View
    {
        $publicBoards = fn (Builder $query) => $query->readableBy($access);
        $categories = ForumCategory::query()
            ->where('is_active', true)
            ->whereHas('boards', $publicBoards)
            ->with(['boards' => fn ($boards) => $boards->readableBy($access)->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(20);

        return view('forum-core::index', compact('categories', 'access'));
    }

    public function board(ForumAccess $access, string $boardSlug): View
    {
        $board = ForumBoard::query()->readableBy($access)->where('slug', $boardSlug)->firstOrFail();
        $threads = $board->threads()->publishedContent()->orderByDesc('is_pinned')
            ->orderByRaw('COALESCE(last_post_at, published_at) DESC')
            ->orderByDesc('id')->paginate(20);

        return view('forum-core::board', compact('board', 'threads', 'access'));
    }

    public function thread(ForumAccess $access, PluginRegistry $plugins, string $boardSlug, string $threadId, string $slug): View|RedirectResponse
    {

        $board = ForumBoard::query()->readableBy($access)->where('slug', $boardSlug)->firstOrFail();
        $thread = $board->threads()->publishedContent()->findOrFail($threadId);

        if ($slug !== $thread->slug) {
            return redirect()->route('forum.thread', [$board->slug, $thread->id, $thread->slug], 301);
        }

        $posts = $thread->posts()->publiclyVisible()->orderBy('id')->paginate(20);

        $openingId = $thread->openingPost()->firstOrFail()->id;

        $sidebar = [];
        foreach ($plugins->enabled(ThreadSidebarPlugin::class, ForumHook::ThreadSidebar) as [$plugin, $settings]) {
            $text = $plugin->sidebar($thread, $settings);
            if ($text !== null && $text !== '') {
                $sidebar[] = $text;
            }
        }

        return view('forum-core::thread', compact('board', 'thread', 'posts', 'access', 'openingId', 'sidebar'));
    }
}
