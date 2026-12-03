<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class ForumPosting
{
    public function __construct(private ForumAccess $access) {}

    public function create(string $boardSlug, string $title, string $content): ForumThread
    {
        $actor = $this->access->requireMember();

        return DB::transaction(function () use ($actor, $boardSlug, $title, $content): ForumThread {
            $board = $this->board($boardSlug);
            $thread = new ForumThread;
            $thread->forceFill([
                'uuid' => Str::uuid()->toString(), 'user_id' => $actor->id, 'title' => $title,
                'slug' => Str::limit(Str::slug($title, '-', null), 180, '') ?: 'topic',
                'status' => $board->requires_review ? 'draft' : 'published', 'published_at' => $board->requires_review ? null : now(),
            ]);
            $board->threads()->save($thread);
            $opening = $this->savePost($thread, $actor->id, $content);
            if ($board->requires_review) {
                $opening->forceFill(['status' => 'moderated'])->save();
                app(ForumReview::class)->submit($opening, 'thread', $content, $title);
                $thread->setAttribute('review_pending', true);
            } else {
                $thread->forceFill(['last_post_id' => $opening->id, 'last_post_at' => $opening->created_at])->save();
                event(new ForumContentPublished($thread->id, $opening->id, true));
            }

            return $thread;
        });
    }

    public function reply(string $boardSlug, string $threadId, string $content, ?int $parentId): ForumThread
    {
        $actor = $this->access->requireMember();

        return DB::transaction(function () use ($actor, $boardSlug, $threadId, $content, $parentId): ForumThread {
            $thread = $this->writableThread($boardSlug, $threadId, 'reply');
            if ($parentId !== null) {
                $thread->posts()->publiclyVisible()->findOrFail($parentId);
            }
            $post = $this->savePost($thread, $actor->id, $content, $parentId);
            if ($thread->board->requires_review) {
                $post->forceFill(['status' => 'moderated'])->save();
                app(ForumReview::class)->submit($post, 'reply', $content);
                $thread->setAttribute('review_pending', true);

                return $thread;
            }
            $thread->forceFill([
                'posts_count' => $thread->posts_count + 1,
                'last_post_id' => $post->id,
                'last_post_at' => $post->created_at,
            ])->save();
            event(new ForumContentPublished($thread->id, $post->id, false));

            return $thread;
        });
    }

    public function change(string $boardSlug, string $threadId, string $postId, ?string $content, ?string $title): ForumThread
    {
        $actor = $this->access->requireMember();

        return DB::transaction(function () use ($actor, $boardSlug, $threadId, $postId, $content, $title): ForumThread {
            $thread = $this->writableThread($boardSlug, $threadId, 'edit');
            $post = $thread->posts()->publiclyVisible()->findOrFail($postId);
            abort_unless($actor->owns($post->user_id, $post->admin_id), 404);
            $isOpening = $thread->openingPost()->firstOrFail()->is($post);

            if ($content === null) {
                if ($isOpening) {
                    abort_unless($actor->owns($thread->user_id, $thread->admin_id), 404);
                    $thread->delete();
                }
                $post->delete();
                $thread->refreshPostSummary();
            } else {
                if ($thread->board->requires_review) {
                    app(ForumReview::class)->submit($post, 'edit', $content, $isOpening ? $title : null);
                    $thread->setAttribute('review_pending', true);

                    return $thread;
                }
                DB::table('forum_content_reviews')->where('post_id', $post->id)->where('status', 'pending')
                    ->update(['status' => 'withdrawn', 'revision' => DB::raw('revision + 1'), 'resolved_at' => now(), 'updated_at' => now()]);
                if ($isOpening && $title !== null) {
                    abort_unless($actor->owns($thread->user_id, $thread->admin_id), 404);
                    $thread->forceFill(['title' => $title])->save();
                }
                $post->forceFill(['content' => $content])->save();
            }

            return $thread;
        });
    }

    private function board(string $slug, string $ability = 'create'): ForumBoard
    {
        $board = ForumBoard::query()->readableBy($this->access)->where('slug', $slug)->lockForUpdate()->firstOrFail();
        abort_unless($this->access->can($board, $ability), 403);

        return $board;
    }

    private function writableThread(string $boardSlug, string $threadId, string $ability): ForumThread
    {
        $thread = $this->board($boardSlug, $ability)->threads()->publishedContent()->lockForUpdate()->findOrFail($threadId);
        abort_if($thread->isLocked(), 403);

        return $thread;
    }

    private function savePost(ForumThread $thread, int $memberId, string $content, ?int $parentId = null): ForumPost
    {
        $post = new ForumPost;
        $post->forceFill([
            'uuid' => Str::uuid()->toString(), 'user_id' => $memberId,
            'content' => $content, 'parent_id' => $parentId,
        ]);
        $thread->posts()->save($post);

        return $post;
    }
}
