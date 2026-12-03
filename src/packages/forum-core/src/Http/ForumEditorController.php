<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumEditorAssets;
use B2BMarket\ForumCore\ForumMarkdown;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\OfficialPublishing;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ForumEditorController
{
    public function asset(Request $request, string $asset): BinaryFileResponse
    {
        $path = ForumEditorAssets::path($asset);
        abort_unless(is_file($path), 404);
        $hash = hash_file('sha256', $path);
        abort_unless($request->query('v') === $hash, 404);

        return response()->file($path, [
            'Content-Type' => ForumEditorAssets::FILES[$asset].'; charset=utf-8',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => '"'.$hash.'"',
        ]);
    }

    public function memberPreview(Request $request, ForumAccess $access, ForumMarkdown $markdown, string $boardSlug): JsonResponse
    {
        $member = $access->requireMember();
        $this->limit('member:'.$member->id);
        $board = ForumBoard::query()->readableBy($access)->where('slug', $boardSlug)->firstOrFail();
        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:20000'],
            'thread_id' => ['nullable', 'integer', 'min:1'],
            'post_id' => ['nullable', 'integer', 'min:1'],
        ]);
        if (isset($data['post_id'])) {
            abort_unless(isset($data['thread_id']), 422);
        }
        abort_unless($access->can($board, isset($data['post_id']) ? 'edit' : (isset($data['thread_id']) ? 'reply' : 'create')), 403);
        if (isset($data['thread_id'])) {
            $thread = $board->threads()->publishedContent()->findOrFail($data['thread_id']);
            abort_if($thread->isLocked(), 403);
            if (isset($data['post_id'])) {
                $post = $thread->posts()->publiclyVisible()->findOrFail($data['post_id']);
                abort_unless($member->owns($post->user_id, $post->admin_id), 404);
            }
        }

        return $this->preview($markdown, $data['content'] ?? '', $board->allowsImages());
    }

    public function officialPreview(Request $request, ForumAccess $access, ForumMarkdown $markdown): JsonResponse
    {
        $actor = $access->requireModerator();
        abort_if($actor->role === ForumRole::Moderator, 403);
        $this->limit('admin:'.$actor->id);
        $data = $request->validate([
            'content' => ['nullable', 'string', 'max:20000'],
            'type' => ['required', Rule::in(array_keys(OfficialPublishing::BOARDS))],
        ]);
        $board = ForumBoard::query()->publiclyVisible()->where('slug', OfficialPublishing::BOARDS[$data['type']])->first();
        abort_unless($board?->is_read_only, 422, '請先設定可公開閱讀的唯讀官方版面。');

        return $this->preview($markdown, $data['content'] ?? '', true);
    }

    private function preview(ForumMarkdown $markdown, string $content, bool $allowImages): JsonResponse
    {
        return response()->json(['html' => $markdown->render($content, $allowImages), 'length' => mb_strlen($content), 'limit' => 20000]);
    }

    private function limit(string $actor): void
    {
        $limiter = new RateLimiter(Cache::store(config('forum.rate_limit_store')));
        $key = 'forum:editor-preview:'.$actor;
        if ($limiter->increment($key, 60) > 60) {
            abort(429, '預覽操作過於頻繁，請稍後再試。', ['Retry-After' => (string) $limiter->availableIn($key)]);
        }
    }
}
