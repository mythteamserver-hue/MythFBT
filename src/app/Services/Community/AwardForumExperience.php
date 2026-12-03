<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Support\Facades\DB;

class AwardForumExperience
{
    public function handle(ForumContentPublished $event): void
    {
        if (! MemberCardsPlugin::enabled()) {
            return;
        }
        $thread = ForumThread::query()->publishedContent()->find($event->threadId);
        $post = $thread?->posts()->publiclyVisible()->whereNotNull('user_id')->whereNull('admin_id')->find($event->postId);
        if (! $post) {
            return;
        }
        $settings = app(MemberCards::class)->state()['settings'];
        if (! $settings['auto_exp']) {
            return;
        }
        DB::transaction(function () use ($post, $event, $settings): void {
            $member = DB::table('users')->where('id', $post->user_id)->where('status', 'active')->lockForUpdate()->first();
            if (! $member || DB::table('forum_exp_events')->where('post_id', $post->id)->exists()) {
                return;
            }
            $today = now()->toDateString();
            $used = (int) DB::table('forum_exp_events')->where('user_id', $member->id)->where('award_date', $today)->sum('amount');
            $row = DB::table('forum_member_stats')->where('user_id', $member->id)->lockForUpdate()->first();
            $amount = max(0, min($settings[$event->isOpeningPost ? 'thread_exp' : 'reply_exp'], $settings['daily_cap'] - $used, 1000000000 - ($row?->exp ?? 0)));
            DB::table('forum_exp_events')->insert(['post_id' => $post->id, 'user_id' => $member->id, 'amount' => $amount, 'award_date' => $today, 'created_at' => now()]);
            DB::table('forum_member_stats')->updateOrInsert(['user_id' => $member->id], ['hp' => $row?->hp ?? $settings['hp_default'], 'hp_max' => $row?->hp_max ?? $settings['hp_default'],
                'mp' => $row?->mp ?? $settings['mp_default'], 'mp_max' => $row?->mp_max ?? $settings['mp_default'], 'exp' => ($row?->exp ?? 0) + $amount,
                'revision' => ($row?->revision ?? 0) + 1, 'created_at' => $row?->created_at ?? now(), 'updated_at' => now()]);
        });
    }
}
