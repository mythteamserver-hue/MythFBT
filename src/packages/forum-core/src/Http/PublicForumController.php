<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use B2BMarket\ForumCore\Plugins\ThreadSidebarPlugin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PublicForumController
{
    public function index(ForumAccess $access): View
    {
        $tree = app(ForumBoardTree::class);
        $ids = $tree->indexIds(app(ForumPermissions::class)->readableIds($access->member(), $access->ageLevels()));
        $publicBoards = fn (Builder $query) => $query->readableBy($access)->whereIn('id', $ids);
        $categories = ForumCategory::query()
            ->where('is_active', true)
            ->whereHas('boards', $publicBoards)
            ->with(['boards' => fn ($boards) => $boards->readableBy($access)->whereIn('id', $ids)
                ->withCount(['threads as visible_threads_count' => fn ($threads) => $threads->publishedContent()])
                ->withMax(['threads as latest_visible_at' => fn ($threads) => $threads->publishedContent()], 'published_at')
                ->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')->orderBy('id')
            ->paginate(20);

        return view('forum-core::index', compact('categories', 'access', 'tree'));
    }

    public function board(ForumAccess $access, string $boardSlug): View
    {
        $board = ForumBoard::query()->readableBy($access)->where('slug', $boardSlug)->firstOrFail();
        $threads = $board->threads()->publishedContent()->orderByDesc('is_pinned')
            ->orderByRaw('COALESCE(last_post_at, published_at) DESC')
            ->orderByDesc('id')->paginate(20);

        $children = $board->children()->readableBy($access)->orderBy('sort_order')->orderBy('id')
            ->withCount(['threads as visible_threads_count' => fn ($q) => $q->publishedContent()])->get();
        $breadcrumbs = app(ForumBoardTree::class)->breadcrumbs($board->id, app(ForumPermissions::class)->readableIds($access->member(), $access->ageLevels()));

        return view('forum-core::board', compact('board', 'threads', 'access', 'children', 'breadcrumbs'));
    }

    public function thread(ForumAccess $access, PluginRegistry $plugins, string $boardSlug, string $threadId, string $slug): View|RedirectResponse
    {

        $board = ForumBoard::query()->readableBy($access)->where('slug', $boardSlug)->firstOrFail();
        $thread = $board->threads()->publishedContent()->findOrFail($threadId);

        if ($slug !== $thread->slug) {
            return redirect()->route('forum.thread', [$board->slug, $thread->id, $thread->slug], 301);
        }

        $posts = $thread->posts()->publiclyVisible()->orderBy('id')->paginate(20);

        $opening = $thread->openingPost()->publiclyVisible()->firstOrFail();
        $openingId = $opening->id;

        $sidebar = [];
        foreach ($plugins->enabled(ThreadSidebarPlugin::class, ForumHook::ThreadSidebar) as [$plugin, $settings]) {
            $text = $plugin->sidebar($thread, $settings);
            if ($text !== null && $text !== '') {
                $sidebar[] = $text;
            }
        }

        $breadcrumbs = app(ForumBoardTree::class)->breadcrumbs($board->id, app(ForumPermissions::class)->readableIds($access->member(), $access->ageLevels()));
        $seo = null;
        if (ForumBoard::query()->publiclyVisible()->whereKey($board->id)->exists()) {
            $canonical = route('forum.thread', [$board->slug, $thread->id, $thread->slug]);
            $article = in_array($thread->thread_type, ['ANNOUNCEMENT', 'UPDATE', 'GUIDE'], true);
            $seoCrumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => '討論區', 'item' => route('forum.index')]];
            foreach (app(ForumBoardTree::class)->breadcrumbs($board->id, app(ForumPermissions::class)->readableIds(null, ['none'])) as $crumb) {
                $seoCrumbs[] = ['@type' => 'ListItem', 'position' => count($seoCrumbs) + 1, 'name' => $crumb['name'], 'item' => route('forum.board', $crumb['slug'])];
            }
            $seoCrumbs[] = ['@type' => 'ListItem', 'position' => count($seoCrumbs) + 1, 'name' => $thread->title, 'item' => $canonical];
            $description = Str::limit(Str::squish(strip_tags(Str::markdown($opening->content, [
                'html_input' => 'strip', 'allow_unsafe_links' => false, 'max_nesting_level' => 20,
            ]))), 150);
            $seo = [
                'seoTitle' => $thread->title, 'description' => $description, 'canonical' => $canonical,
                'openGraphType' => 'article',
                'structuredData' => ['@context' => 'https://schema.org', '@graph' => [
                    [
                        '@type' => $article ? 'Article' : 'DiscussionForumPosting',
                        'headline' => $thread->title, 'description' => $description,
                        'url' => $canonical, 'datePublished' => $thread->published_at->toAtomString(),
                    ],
                    [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => $seoCrumbs,
                    ],
                ]],
            ];
        }

        $member = $access->member();
        $engagement = null;
        if (config('forum.write_routes') && $member !== null) {
            $engagement = [
                'subscribed' => DB::table('forum_thread_subscriptions')
                    ->where(['user_id' => $member->id, 'thread_id' => $thread->id])->exists(),
                'reactions' => DB::table('forum_reactions')->where('user_id', $member->id)
                    ->where(function ($query) use ($thread, $posts): void {
                        $query->where(['reactable_type' => 'thread', 'reactable_id' => $thread->id])
                            ->orWhere(fn ($post) => $post->where('reactable_type', 'post')
                                ->whereIn('reactable_id', $posts->getCollection()->modelKeys()));
                    })->get()->groupBy(fn ($reaction) => $reaction->reactable_type.':'.$reaction->reactable_id),
            ];
        }

        return view('forum-core::thread', compact('board', 'thread', 'posts', 'access', 'openingId', 'sidebar', 'seo', 'engagement', 'breadcrumbs'));
    }
}
