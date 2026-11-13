<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumPost;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class OfficialPublishing
{
    public const BOARDS = ['ANNOUNCEMENT' => 'official', 'UPDATE' => 'updates'];

    public function __construct(private ForumAccess $access) {}

    public function publish(string $type, string $title, string $content, array $metadata): ForumThread
    {
        $actor = $this->access->requireModerator();
        abort_if($actor->role === ForumRole::Moderator, 403);
        $slug = self::BOARDS[$type] ?? abort(422);

        return DB::transaction(function () use ($type, $title, $content, $metadata, $slug, $actor): ForumThread {
            $board = ForumBoard::query()->publiclyVisible()->where('slug', $slug)->lockForUpdate()->first();
            abort_unless($board?->is_read_only, 422, '請先設定可公開閱讀的唯讀官方版面。');

            $thread = new ForumThread;
            $thread->forceFill([
                'uuid' => Str::uuid()->toString(), 'admin_id' => $actor->id, 'title' => $title,
                'slug' => Str::limit(Str::slug($title), 180, '') ?: strtolower($type),
                'thread_type' => $type, 'status' => 'published', 'published_at' => now(),
                'metadata' => $metadata ?: null,
            ]);
            $board->threads()->save($thread);

            $post = new ForumPost;
            $post->forceFill(['uuid' => Str::uuid()->toString(), 'admin_id' => $actor->id, 'content' => $content]);
            $thread->posts()->save($post);
            $thread->forceFill(['last_post_id' => $post->id, 'last_post_at' => $post->created_at])->save();
            event(new ForumContentPublished($thread->id, $post->id, true));

            return $thread;
        });
    }
}
