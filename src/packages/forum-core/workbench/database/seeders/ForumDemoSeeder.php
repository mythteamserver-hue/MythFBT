<?php

namespace B2BMarket\ForumCore\Workbench;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForumDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            DB::table('users')->insertOrIgnore(['id' => 1]);
            DB::table('admins')->insertOrIgnore(['id' => 1]);
            $officialCategory = DB::table('forum_categories')->where('slug', 'official')->value('id');
            $officialCategory ??= DB::table('forum_categories')->insertGetId([
                'uuid' => Str::uuid()->toString(), 'name' => '官方資訊', 'slug' => 'official',
            ]);
            foreach (['official' => '官方公告', 'updates' => '系統更新'] as $slug => $name) {
                DB::table('forum_boards')->insertOrIgnore([
                    'uuid' => Str::uuid()->toString(), 'name' => $name, 'slug' => $slug,
                    'forum_category_id' => $officialCategory, 'is_read_only' => true,
                ]);
            }
            $categoryId = DB::table('forum_categories')->where('slug', 'community')->value('id');
            $categoryId ??= DB::table('forum_categories')->insertGetId([
                'uuid' => Str::uuid()->toString(), 'name' => '會員交流', 'slug' => 'community',
            ]);

            $boardId = DB::table('forum_boards')->where('slug', 'general')->value('id');
            $boardId ??= DB::table('forum_boards')->insertGetId([
                'uuid' => Str::uuid()->toString(), 'name' => '一般交流', 'slug' => 'general',
                'forum_category_id' => $categoryId,
            ]);

            if (DB::table('forum_threads')->where('forum_board_id', $boardId)->where('slug', 'welcome')->exists()) {
                return;
            }

            $threadId = DB::table('forum_threads')->insertGetId([
                'uuid' => Str::uuid()->toString(), 'forum_board_id' => $boardId, 'user_id' => 1,
                'title' => '歡迎來到論壇測試站', 'slug' => 'welcome', 'status' => 'published',
                'published_at' => now(),
            ]);
            $postId = DB::table('forum_posts')->insertGetId([
                'uuid' => Str::uuid()->toString(), 'thread_id' => $threadId, 'user_id' => 1,
                'content' => "這裡可以預覽論壇的公開閱讀流程。\n\n**請從版面選擇主題。**",
                'created_at' => now(),
            ]);
            DB::table('forum_threads')->where('id', $threadId)->update([
                'last_post_id' => $postId,
                'last_post_at' => now(),
            ]);
        });
    }
}
