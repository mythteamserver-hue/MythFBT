<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumEngagementController
{
    public const REACTIONS = ['LIKE' => '讚', 'HELPFUL' => '有幫助', 'THANKS' => '感謝'];

    public function subscriptions(ForumAccess $access): View
    {
        $member = $access->requireMember();
        $threads = ForumThread::query()->readableBy($access)->with('board')
            ->whereIn('forum_threads.id', DB::table('forum_thread_subscriptions')->select('thread_id')->where('user_id', $member->id))
            ->latest('published_at')->orderByDesc('id')->simplePaginate(20);

        return view('forum-core::subscriptions', compact('threads'));
    }

    public function subscription(Request $request, ForumAccess $access, string $threadId): RedirectResponse
    {
        $member = $access->requireMember();
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $key = ['user_id' => $member->id, 'thread_id' => (int) $threadId];
        $table = DB::table('forum_thread_subscriptions');

        if ($data['enabled']) {
            $thread = $this->visibleThread($access, $threadId);
            abort_unless($access->can($thread->board, 'subscribe'), 403);
            $table->insertOrIgnore($key);
        } else {
            $table->where($key)->delete();
        }

        return back()->with('success', '追蹤設定已更新。');
    }

    public function reaction(Request $request, ForumAccess $access, string $threadId, ?string $postId = null): RedirectResponse
    {
        $member = $access->requireMember();
        $data = $request->validate(['reaction' => ['required', Rule::in(array_keys(self::REACTIONS))], 'enabled' => ['required', 'boolean']]);
        $thread = $this->visibleThread($access, $threadId);
        abort_unless($access->can($thread->board, 'react'), 403);
        $target = $postId === null ? $thread : $thread->posts()->publiclyVisible()->findOrFail($postId);
        $key = [
            'user_id' => $member->id, 'reactable_type' => $postId === null ? 'thread' : 'post',
            'reactable_id' => $target->id, 'reaction_type' => $data['reaction'],
        ];
        $table = DB::table('forum_reactions');

        if ($data['enabled']) {
            $table->insertOrIgnore($key + ['created_at' => now(), 'updated_at' => now()]);
        } else {
            $table->where($key)->delete();
        }

        return back()->with('success', '反應已更新。');
    }

    public function report(Request $request, ForumAccess $access, string $threadId, ?string $postId = null): RedirectResponse
    {
        $member = $access->requireMember();
        $key = 'forum:report:'.$member->id;
        $limiter = new RateLimiter(Cache::store(config('forum.rate_limit_store')));
        abort_if($limiter->increment($key, 3600) > 5, 429, '檢舉次數已達上限。', ['Retry-After' => (string) $limiter->availableIn($key)]);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($access, $member, $threadId, $postId, $data): void {
            $thread = ForumThread::query()->readableBy($access)->lockForUpdate()->findOrFail($threadId);
            abort_unless($access->can($thread->board, 'report'), 403);
            $target = $postId === null ? $thread : $thread->posts()->publiclyVisible()->findOrFail($postId);
            $report = [
                'user_id' => $member->id, 'reportable_type' => $postId === null ? 'thread' : 'post',
                'reportable_id' => $target->id, 'status' => 'open',
            ];
            if (! DB::table('forum_reports')->where($report)->exists()) {
                DB::table('forum_reports')->insert($report + ['reason' => $data['reason'], 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        return back()->with('success', '檢舉已送出。');
    }

    private function visibleThread(ForumAccess $access, string $threadId): ForumThread
    {
        return ForumThread::query()->readableBy($access)->findOrFail($threadId);
    }
}
