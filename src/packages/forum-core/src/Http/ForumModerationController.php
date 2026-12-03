<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumModerationService;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumThread;
use B2BMarket\ForumCore\Plugins\AdminNavigationPlugin;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumModerationController
{
    public function index(ForumAccess $access, PluginRegistry $plugins): View
    {
        $actor = $access->requireModerator();
        $scope = $access->moderatorBoards();
        $boards = ForumBoard::query()->when($scope !== null, fn ($q) => $q->whereIn('id', $scope))->orderBy('name')->get();
        $threads = ForumThread::query()->when($scope !== null, fn ($q) => $q->whereIn('forum_board_id', $scope))->with('board')->latest('id')->paginate(20);

        $pluginLinks = [];
        foreach ($plugins->enabled(AdminNavigationPlugin::class, ForumHook::AdminNavigation) as $id => [$plugin, $settings]) {
            if ($label = $plugin->navigationLabel($settings)) {
                $pluginLinks[$id] = $label;
            }
        }

        $reports = DB::table('forum_reports')->where('status', 'open');
        app(ForumPermissions::class)->scopeReports($reports, $actor);
        $openReports = $reports->count();

        return view('forum-core::moderation', compact('actor', 'boards', 'threads', 'pluginLinks', 'openReports'));
    }

    public function show(ForumAccess $access, string $threadId): View
    {
        $access->requireModerator();
        $thread = ForumThread::query()->with('board')->findOrFail($threadId);
        $access->assertModerates($thread->forum_board_id);
        $posts = $thread->posts()->orderBy('id')->paginate(20);

        return view('forum-core::moderation-posts', compact('thread', 'posts'));
    }

    public function thread(Request $request, ForumModerationService $moderation, string $threadId): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['pin', 'unpin', 'lock', 'unlock', 'hide', 'restore', 'move'])],
            'reason' => ['required', 'string', 'max:1000'],
            'board_id' => ['required_if:action,move', 'nullable', 'integer', 'min:1'],
        ]);
        $moderation->thread($threadId, $data['action'], $data['reason'], isset($data['board_id']) ? (int) $data['board_id'] : null);

        return redirect()->route('forum.admin.index');
    }

    public function post(Request $request, ForumModerationService $moderation, string $threadId, string $postId): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['hide', 'restore'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $moderation->post($threadId, $postId, $data['action'], $data['reason']);

        return redirect()->route('forum.admin.show', $threadId);
    }

    public function board(Request $request, ForumAccess $access, ForumModerationService $moderation, string $boardId): RedirectResponse
    {
        abort_if($access->requireModerator()->role === ForumRole::Moderator, 403);
        $data = $request->validate([
            'age_requirement' => ['required', Rule::in(['none', 'declared', 'verified'])],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $moderation->board($boardId, $data['age_requirement'], $data['reason']);

        return redirect()->route('forum.admin.index');
    }
}
