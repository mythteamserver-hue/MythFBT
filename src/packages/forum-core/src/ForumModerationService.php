<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final readonly class ForumModerationService
{
    public function __construct(private ForumAccess $access, private Request $request) {}

    public function thread(string $id, string $action, string $reason, ?int $destination): void
    {
        $actor = $this->access->requireModerator();

        DB::transaction(function () use ($actor, $id, $action, $reason, $destination): void {
            $metadata = [];
            if ($action === 'move') {
                $source = ForumThread::query()->findOrFail($id)->forum_board_id;
                $boards = ForumBoard::query()->whereKey([$source, $destination])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                abort_unless($boards->has($source) && $boards->has($destination), 404);
            }

            $thread = ForumThread::query()->lockForUpdate()->findOrFail($id);
            $this->access->assertModerates($thread->forum_board_id);
            if ($action === 'move') {
                $this->access->assertModerates((int) $destination);
                abort_if($thread->forum_board_id !== $source, 409);
                abort_unless(
                    $boards[$source]->age_requirement === $boards[$destination]->age_requirement
                        && $boards[$source]->minimum_role === $boards[$destination]->minimum_role,
                    422,
                    '只能移至存取條件相同的版面。',
                );
                abort_unless(app(ForumPermissions::class)->sameAudience($source, (int) $destination), 422, '只能移至群組閱讀權限相同的版面。');
                $metadata = ['from_board_id' => $source, 'to_board_id' => $destination];
            }

            $changes = match ($action) {
                'pin' => ['is_pinned' => true],
                'unpin' => ['is_pinned' => false],
                'lock' => ['is_locked' => true],
                'unlock' => $thread->status === 'locked' ? ['is_locked' => false, 'status' => 'published'] : ['is_locked' => false],
                'hide' => $this->hideThread($thread),
                'restore' => $this->restoreThread($thread),
                'move' => ['forum_board_id' => $destination],
            };
            $thread->forceFill($changes)->save();
            $this->log($actor, $action, 'thread', $thread->id, $reason, $metadata);
        });
    }

    public function post(string $threadId, string $postId, string $action, string $reason): void
    {
        $actor = $this->access->requireModerator();

        DB::transaction(function () use ($actor, $threadId, $postId, $action, $reason): void {
            $thread = ForumThread::query()->lockForUpdate()->findOrFail($threadId);
            $this->access->assertModerates($thread->forum_board_id);
            $post = $thread->posts()->findOrFail($postId);
            $from = $action === 'hide' ? 'published' : 'hidden';
            abort_unless($post->status === $from, 422);
            $post->forceFill(['status' => $action === 'hide' ? 'hidden' : 'published'])->save();
            $thread->refreshPostSummary();
            $this->log($actor, $action, 'post', $post->id, $reason, ['thread_id' => $thread->id]);
        });
    }

    public function board(string $id, string $ageRequirement, string $reason): void
    {
        $actor = $this->access->requireModerator();
        abort_if($actor->role === ForumRole::Moderator, 403);

        DB::transaction(function () use ($actor, $id, $ageRequirement, $reason): void {
            app(ForumBoardTree::class)->lockStructure();
            $board = ForumBoard::query()->lockForUpdate()->findOrFail($id);
            $previous = $board->age_requirement;
            $board->forceFill(['age_requirement' => $ageRequirement])->save();
            $this->log($actor, 'change_age_requirement', 'board', $board->id, $reason, ['from' => $previous, 'to' => $ageRequirement]);
            app(ForumBoardTree::class)->structureChanged($actor);
        });
    }

    private function hideThread(ForumThread $thread): array
    {
        abort_unless(in_array($thread->status, ['published', 'locked'], true), 422);

        return ['status' => 'hidden', 'is_locked' => $thread->isLocked()];
    }

    private function restoreThread(ForumThread $thread): array
    {
        abort_unless($thread->status === 'hidden' && $thread->published_at !== null, 422);

        return ['status' => 'published'];
    }

    private function log(ForumActor $actor, string $action, string $target, int $id, string $reason, array $metadata): void
    {
        DB::table('forum_moderation_logs')->insert([
            'admin_id' => $actor->id, 'action' => $action, 'target_type' => $target, 'target_id' => $id,
            'reason' => $reason, 'ip' => $this->request->ip(),
            'metadata' => $metadata === [] ? null : json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);
    }
}
