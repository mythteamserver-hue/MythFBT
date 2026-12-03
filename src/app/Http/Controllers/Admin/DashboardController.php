<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Forum\ForumHealth;
use App\Services\Forum\ForumVersion;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\ForumReview;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumThread;
use B2BMarket\ForumCore\Plugins\PluginHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(ForumAccess $access, ForumPermissions $permissions, ForumReview $review, ForumHealth $health, ForumVersion $version): View
    {
        $actor = $access->requireModerator();
        $scope = $access->moderatorBoards();
        $key = 'forum:dashboard:v1:'.$actor->id.':'.hash('sha256', json_encode($scope));
        $stats = Cache::store(config('forum-dashboard.snapshot_store'))->remember($key, 30, function () use ($scope, $actor, $permissions, $review): array {
            $threads = ForumThread::query()->when($scope !== null, fn ($q) => $q->whereIn('forum_board_id', $scope));
            $posts = DB::table('forum_posts as posts')->join('forum_threads as threads', 'threads.id', '=', 'posts.thread_id')
                ->whereNull('posts.deleted_at')->whereNull('threads.deleted_at')
                ->when($scope !== null, fn ($q) => $q->whereIn('threads.forum_board_id', $scope));
            $reports = DB::table('forum_reports')->where('status', 'open');
            $permissions->scopeReports($reports, $actor);
            $pending = $review->queue()->where('reviews.status', 'pending')->when($scope !== null, fn ($q) => $q->whereIn('threads.forum_board_id', $scope));

            return ['threads' => (clone $threads)->count(), 'posts' => (clone $posts)->count(),
                'today_threads' => (clone $threads)->where('created_at', '>=', now()->startOfDay())->count(),
                'today_posts' => (clone $posts)->where('posts.created_at', '>=', now()->startOfDay())->count(),
                'pending' => $pending->count(), 'reports' => $reports->count(),
                'active_members' => (clone $posts)->where('posts.created_at', '>=', now()->subDay())->whereNotNull('posts.user_id')->distinct()->count('posts.user_id'),
                'checked_at' => now()->toIso8601String()];
        });
        $system = null;
        if ($actor->role !== ForumRole::Moderator) {
            $installed = DB::table('forum_plugins')->get()->keyBy('id');
            $plugins = ['installed' => $installed->count(), 'enabled' => $installed->where('enabled', true)->count(),
                'disabled' => $installed->where('enabled', false)->count(), 'abnormal' => 0, 'items' => []];
            try {
                $plugins = app(PluginHealth::class)->overview($installed);
            } catch (\Throwable) {
                $plugins['abnormal'] = $plugins['enabled'];
                $plugins['error'] = '插件註冊失敗，請檢查設定與伺服器日誌。';
            }
            $maintenance = ForumThread::query()->publiclyVisible()->where('thread_type', 'ANNOUNCEMENT')->where('metadata->maintenance', true)->latest('published_at')->first();
            $system = ['health' => $health->snapshot(), 'maintenance' => $maintenance?->title,
                'plugins' => $plugins, 'build' => $version->installed(), 'release' => $version->state(), 'source' => $version->source(),
                'forum_enabled' => (bool) config('forum.public_routes'), 'writes_enabled' => (bool) config('forum.write_routes')];
        }

        return view('admin.dashboard', compact('actor', 'scope', 'stats', 'system'));
    }

    public function version(Request $request, ForumAccess $access, ForumVersion $version): RedirectResponse
    {
        $actor = $access->requireModerator();
        abort_if($actor->role === ForumRole::Moderator, 403);
        $data = $request->validate(['action' => ['required', Rule::in(['configure', 'check'])]]);
        if ($data['action'] === 'configure') {
            $access->requireSuperAdmin();
            $source = $request->validate(['owner' => ['nullable', 'required_with:repository', 'string', 'max:39', 'regex:/^[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?$/D'],
                'repository' => ['nullable', 'required_with:owner', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9_.-]*$/D']]);
            $version->configure(['owner' => $source['owner'] ?? '', 'repository' => $source['repository'] ?? ''], $actor, $request->ip());
        } else {
            $version->refresh(true);
        }

        return redirect()->route('admin.dashboard')->with('success', $data['action'] === 'configure' ? '版本來源已儲存。' : '版本檢查已執行，請查看檢查結果。');
    }
}
