<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumPosting;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ForumPostingController
{
    public function declareAdult(Request $request, ForumAccess $access): RedirectResponse
    {
        $request->validate(['adult' => ['accepted']]);
        $access->declareAdult();

        return redirect()->route('forum.index');
    }

    public function create(Request $request, ForumAccess $access, ForumPosting $posting, string $boardSlug): RedirectResponse
    {
        $this->limit($access, 'thread', 5);
        $data = $request->validate(['title' => ['required', 'string', 'max:180'], 'content' => ['required', 'string', 'max:20000']]);

        return $this->toThread($boardSlug, $posting->create($boardSlug, $data['title'], $data['content']));
    }

    public function reply(Request $request, ForumAccess $access, ForumPosting $posting, string $boardSlug, string $threadId): RedirectResponse
    {
        $this->limit($access, 'reply', 20);
        $data = $request->validate(['content' => ['required', 'string', 'max:20000'], 'parent_id' => ['nullable', 'integer', 'min:1']]);

        return $this->toThread($boardSlug, $posting->reply($boardSlug, $threadId, $data['content'], isset($data['parent_id']) ? (int) $data['parent_id'] : null));
    }

    public function update(Request $request, ForumPosting $posting, string $boardSlug, string $threadId, string $postId): RedirectResponse
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:20000'], 'title' => ['sometimes', 'required', 'string', 'max:180']]);

        return $this->toThread($boardSlug, $posting->change($boardSlug, $threadId, $postId, $data['content'], $data['title'] ?? null));
    }

    public function delete(ForumPosting $posting, string $boardSlug, string $threadId, string $postId): RedirectResponse
    {
        $thread = $posting->change($boardSlug, $threadId, $postId, null, null);

        return $thread->trashed() ? redirect()->route('forum.board', $boardSlug) : $this->toThread($boardSlug, $thread);
    }

    private function toThread(string $boardSlug, ForumThread $thread): RedirectResponse
    {
        if ($thread->review_pending) {
            return redirect()->route('forum.member.submissions')->with('success', '已送出審核，通過後才會公開。');
        }

        return redirect()->route('forum.thread', [$boardSlug, $thread->id, $thread->slug]);
    }

    private function limit(ForumAccess $access, string $action, int $max): void
    {
        $key = 'forum:'.$action.':'.$access->requireMember()->id;
        $store = config('forum.rate_limit_store');
        $limiter = new RateLimiter(Cache::store($store));

        if ($limiter->increment($key, 600) > $max) {
            abort(429, '操作過於頻繁，請稍後再試。', ['Retry-After' => (string) $limiter->availableIn($key)]);
        }
    }
}
