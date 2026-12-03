<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class ForumReview
{
    public function __construct(private ForumAccess $access, private Request $request) {}

    public function queue(): Builder
    {
        return DB::table('forum_content_reviews as reviews')
            ->join('forum_posts as posts', 'posts.id', '=', 'reviews.post_id')
            ->join('forum_threads as threads', 'threads.id', '=', 'posts.thread_id')
            ->join('forum_boards as boards', 'boards.id', '=', 'threads.forum_board_id')
            ->whereNull('posts.deleted_at')->whereNull('threads.deleted_at')
            ->select('reviews.*', 'threads.title as thread_title', 'threads.forum_board_id', 'boards.name as board_name');
    }

    public function submit(ForumPost $post, string $kind, string $content, ?string $title = null): void
    {
        $previous = DB::table('forum_content_reviews')->where('post_id', $post->id)->lockForUpdate()->first();
        DB::table('forum_content_reviews')->updateOrInsert(['post_id' => $post->id], [
            'user_id' => $post->user_id, 'kind' => $kind, 'status' => 'pending', 'content' => $content, 'title' => $title,
            'revision' => ($previous?->revision ?? 0) + 1, 'reviewed_by' => null, 'reason' => null, 'resolved_at' => null,
            'created_at' => $previous?->created_at ?? now(), 'updated_at' => now(),
        ]);
    }

    public function resolve(int $id, int $revision, string $action, string $reason): void
    {
        abort_unless(in_array($action, ['approve', 'reject', 'withdraw'], true), 422);
        $actor = $action === 'withdraw' ? $this->access->requireMember() : $this->access->requireModerator();
        DB::transaction(function () use ($id, $revision, $action, $reason, $actor): void {
            $pointer = DB::table('forum_content_reviews')->where('id', $id)->firstOrFail();
            $postPointer = ForumPost::query()->findOrFail($pointer->post_id);
            $thread = ForumThread::query()->lockForUpdate()->findOrFail($postPointer->thread_id);
            $post = $thread->posts()->lockForUpdate()->findOrFail($pointer->post_id);
            $review = DB::table('forum_content_reviews')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($action === 'withdraw') {
                abort_unless($actor->owns($post->user_id, $post->admin_id) && $review->user_id === $actor->id, 404);
            } else {
                $this->access->assertModerates($thread->forum_board_id);
            }
            abort_unless($review->status === 'pending' && $review->revision === $revision, 409, '送審資料已變更，請重新整理。');
            if ($action === 'approve') {
                $board = ForumBoard::query()->whereKey($thread->forum_board_id)->firstOrFail();
                $author = new ForumActor($review->user_id, ForumRole::Member);
                $ability = match ($review->kind) {
                    'thread' => 'create', 'reply' => 'reply', default => 'edit'
                };
                abort_unless($board->is_active && $board->category->is_active && ! $thread->isLocked()
                    && app(ForumPermissions::class)->allowed($board, $ability, $author), 422, '作者或版面權限已變更。');
                if ($column = config('forum.member_status_column')) {
                    abort_unless(DB::table(config('forum.tables.members'))->where('id', $author->id)->where($column, 'active')->exists(), 422);
                }
                abort_unless($review->kind === 'thread'
                    ? $thread->status === 'draft' && $thread->published_at === null && $post->status === 'moderated'
                    : $thread->status === 'published' && $thread->published_at !== null
                        && $post->status === ($review->kind === 'edit' ? 'published' : 'moderated'), 422, '內容已被隱藏或狀態不符。');
                $post->forceFill(['content' => $review->content, 'status' => 'published'])->save();
                if ($review->title !== null) {
                    abort_unless($thread->openingPost()->firstOrFail()->is($post), 422);
                    $thread->forceFill(['title' => $review->title]);
                }
                if ($review->kind === 'thread') {
                    $thread->forceFill(['status' => 'published', 'published_at' => now()]);
                }
                $thread->save();
                $thread->refreshPostSummary();
                if ($review->kind !== 'edit') {
                    event(new ForumContentPublished($thread->id, $post->id, $review->kind === 'thread'));
                }
            }
            DB::table('forum_content_reviews')->where('id', $id)->update([
                'status' => match ($action) {
                    'approve' => 'approved', 'reject' => 'rejected', default => 'withdrawn'
                },
                'revision' => $revision + 1, 'reviewed_by' => $action === 'withdraw' ? null : $actor->id,
                'reason' => $reason, 'resolved_at' => now(), 'updated_at' => now(),
            ]);
            if ($action !== 'withdraw') {
                DB::table('forum_moderation_logs')->insert([
                    'admin_id' => $actor->id, 'action' => 'review.'.$action, 'target_type' => 'post', 'target_id' => $post->id,
                    'reason' => $reason, 'metadata' => json_encode(['review_id' => $id, 'revision' => $revision]),
                    'ip' => $this->request->ip(), 'created_at' => now(),
                ]);
            }
        });
    }

    public function resubmit(int $id, int $revision, string $content, ?string $title): void
    {
        $actor = $this->access->requireMember();
        DB::transaction(function () use ($id, $revision, $content, $title, $actor): void {
            $pointer = DB::table('forum_content_reviews')->where('id', $id)->where('user_id', $actor->id)->firstOrFail();
            $postPointer = ForumPost::query()->findOrFail($pointer->post_id);
            $thread = ForumThread::query()->lockForUpdate()->findOrFail($postPointer->thread_id);
            $post = $thread->posts()->lockForUpdate()->findOrFail($pointer->post_id);
            $review = DB::table('forum_content_reviews')->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->owns($post->user_id, $post->admin_id), 404);
            abort_unless($review->revision === $revision && in_array($review->status, ['pending', 'rejected', 'withdrawn'], true), 409);
            $board = ForumBoard::query()->readableBy($this->access)->findOrFail($thread->forum_board_id);
            $ability = match ($review->kind) {
                'thread' => 'create', 'reply' => 'reply', default => 'edit'
            };
            abort_unless(! $thread->isLocked() && $this->access->can($board, $ability), 403);
            abort_unless($review->kind === 'thread' ? $thread->status === 'draft' && $post->status === 'moderated'
                : $thread->status === 'published' && $post->status === ($review->kind === 'edit' ? 'published' : 'moderated'), 422);
            abort_if($review->title !== null && ($title === null || trim($title) === ''), 422);
            $this->submit($post, $review->kind, $content, $review->title !== null ? $title : null);
        });
    }
}
