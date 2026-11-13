<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_schema_rejects_invalid_authors_cross_thread_references_and_duplicate_actions(): void
    {
        DB::table('users')->insert(['id' => 1, 'name' => '測試會員', 'email' => 'schema@example.test', 'password' => 'test-only']);
        DB::table('admins')->insert([
            'id' => 1, 'uuid' => Str::uuid()->toString(), 'name' => '測試管理員',
            'email' => 'schema-admin@example.test', 'password' => 'test-only',
        ]);
        $category = DB::table('forum_categories')->insertGetId(['uuid' => Str::uuid()->toString(), 'name' => '分類', 'slug' => 'category']);
        $board = DB::table('forum_boards')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'forum_category_id' => $category, 'name' => '版面', 'slug' => 'board',
        ]);
        $thread = fn (array $author = []) => DB::table('forum_threads')->insertGetId($author + [
            'uuid' => Str::uuid()->toString(), 'forum_board_id' => $board, 'title' => '測試', 'slug' => 'same-slug',
        ]);
        $this->assertConstraintRejects(fn () => $thread());
        $this->assertConstraintRejects(fn () => $thread(['user_id' => 1, 'admin_id' => 1]));
        $this->assertConstraintRejects(fn () => $thread(['user_id' => 999]));

        $first = $thread(['user_id' => 1]);
        $second = $thread(['admin_id' => 1]);
        $post = fn (int $threadId, array $attributes = []) => DB::table('forum_posts')->insertGetId($attributes + [
            'uuid' => Str::uuid()->toString(), 'thread_id' => $threadId, 'user_id' => 1, 'content' => '回覆',
        ]);
        $opening = $post($first);
        $this->assertConstraintRejects(fn () => $post($first, ['user_id' => null]));
        $this->assertConstraintRejects(fn () => $post($first, ['admin_id' => 1]));
        $this->assertConstraintRejects(fn () => $post($second, ['parent_id' => $opening]));
        $this->assertConstraintRejects(fn () => DB::table('forum_threads')->where('id', $second)->update(['last_post_id' => $opening]));
        $this->assertSame(1, DB::table('forum_threads')->where('id', $first)->update(['last_post_id' => $opening]));

        $subscription = ['user_id' => 1, 'thread_id' => $first];
        $reaction = ['user_id' => 1, 'reactable_type' => 'thread', 'reactable_id' => $first, 'reaction_type' => 'LIKE'];
        DB::table('forum_thread_subscriptions')->insert($subscription);
        DB::table('forum_reactions')->insert($reaction);
        $this->assertConstraintRejects(fn () => DB::table('forum_thread_subscriptions')->insert($subscription));
        $this->assertConstraintRejects(fn () => DB::table('forum_reactions')->insert($reaction));
    }

    private function assertConstraintRejects(callable $operation): void
    {
        try {
            DB::transaction($operation);
        } catch (QueryException $exception) {
            $this->assertStringStartsWith('23', (string) $exception->getCode());

            return;
        }

        $this->fail('The database accepted a row that violates a forum constraint.');
    }
}
