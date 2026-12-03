<?php

namespace App\Services\Forum;

use App\Models\User;
use App\Notifications\ForumReplyNotification;
use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Support\Facades\DB;

class SendForumReplyNotifications
{
    public function handle(ForumContentPublished $event): void
    {
        if ($event->isOpeningPost) {
            return;
        }

        $thread = ForumThread::query()->publishedContent()->find($event->threadId);
        $post = $thread?->posts()->publiclyVisible()->find($event->postId);
        if ($post === null) {
            return;
        }

        $subscribers = DB::table('forum_thread_subscriptions')->select('user_id')->where('thread_id', $thread->id);
        User::query()->where('status', 'active')->where(function ($query) use ($thread, $subscribers): void {
            $query->whereIn('id', $subscribers);
            if ($thread->user_id !== null) {
                $query->orWhere('id', $thread->user_id);
            }
        })->when($post->user_id !== null, fn ($query) => $query->where('id', '<>', $post->user_id))
            ->eachById(function (User $member) use ($thread, $event): void {
                if (app(ForumPermissions::class)->allowed($thread->board, 'view', new ForumActor($member->id, ForumRole::Member))) {
                    $member->notify(new ForumReplyNotification($event));
                }
            });
    }
}
