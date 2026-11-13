<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumWriteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['forum.write_routes' => true, 'forum.rate_limit_store' => env('FORUM_TEST_RATE_STORE', 'array')]);
        require base_path('vendor/b2bmarket/forum-core/routes/web.php');
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_member_can_post_quote_edit_and_delete_own_content(): void
    {
        $this->board();
        $member = $this->member();
        $this->actingAs($member, 'web');
        [$thread, $opening] = $this->publish();

        $posts = "/member/forum/general/threads/{$thread}/posts";
        $this->post($posts, ['content' => '引用回覆', 'parent_id' => $opening])->assertRedirect();
        $reply = DB::table('forum_posts')->where('parent_id', $opening)->value('id');
        $this->assertDatabaseHas('forum_threads', ['id' => $thread, 'posts_count' => 1, 'last_post_id' => $reply]);
        $this->patch("{$posts}/{$reply}", ['content' => '編輯後'])->assertRedirect();
        $this->assertDatabaseHas('forum_posts', ['id' => $reply, 'content' => '編輯後']);

        $this->actingAs($this->member(), 'web');
        $this->patchJson("{$posts}/{$reply}", ['content' => '越權'])->assertNotFound();
        $this->deleteJson("{$posts}/{$opening}")->assertNotFound();

        $this->actingAs($member, 'web');
        $this->delete("{$posts}/{$reply}")->assertRedirect();
        $this->assertSoftDeleted('forum_posts', ['id' => $reply]);
        $this->assertDatabaseHas('forum_threads', ['id' => $thread, 'posts_count' => 0, 'last_post_id' => $opening]);
        $this->delete("{$posts}/{$opening}")->assertRedirect('/forum/general');
        $this->assertSoftDeleted('forum_threads', ['id' => $thread]);
    }

    public function test_guest_inactive_member_and_read_only_board_cannot_publish_and_member_has_a_quota(): void
    {
        $board = $this->board();
        $create = '/member/forum/general/threads';
        $data = ['title' => '測試主題', 'content' => '測試正文'];
        $this->postJson($create, $data)->assertUnauthorized();
        $this->actingAs($this->member('suspended'), 'web')->post($create, $data)->assertRedirect(route('member.login'));
        $this->actingAs($this->member(), 'web');
        DB::table('forum_boards')->where('id', $board)->update(['is_read_only' => true]);
        $this->postJson($create, $data)->assertForbidden();
        DB::table('forum_boards')->where('id', $board)->update(['is_read_only' => false]);
        for ($count = 0; $count < 4; $count++) {
            $this->post($create, $data)->assertRedirect();
        }
        $this->postJson($create, $data)->assertTooManyRequests();
        $this->assertDatabaseCount('forum_threads', 4);
    }

    public function test_adult_declaration_is_bound_to_the_member_and_verified_board_requires_verification(): void
    {
        $board = $this->board();
        $member = $this->member();
        $this->actingAs($member, 'web');
        [$thread] = $this->publish(content: '受限正文 ![圖片](https://example.test/adult.png)');
        DB::table('forum_boards')->where('id', $board)->update(['age_requirement' => 'declared']);
        $url = "/forum/general/{$thread}-topic";
        $this->get($url)->assertNotFound();
        $this->get("/forum/general/{$thread}-wrong")->assertNotFound();
        $this->postJson("/member/forum/general/threads/{$thread}/posts", ['content' => '未聲明'])->assertNotFound();
        $this->post('/member/forum/age-declaration', ['adult' => '1'])->assertRedirect('/forum');
        $this->get($url)->assertOk()->assertSee('受限正文')->assertDontSee('<img', false)
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->actingAs($this->member(), 'web')->get($url)->assertNotFound();
        $this->actingAs($member, 'web');
        DB::table('forum_boards')->where('id', $board)->update(['age_requirement' => 'verified']);
        $this->get($url)->assertNotFound();

        $this->app->instance(ForumIdentity::class, new class($member->id) implements ForumIdentity
        {
            public bool $verified = true;

            public function __construct(private int $id) {}

            public function member(): ForumActor
            {
                return new ForumActor($this->id, ForumRole::Member, $this->verified);
            }

            public function administrator(): ?ForumActor
            {
                return null;
            }
        });
        $this->get($url)->assertOk();
        $this->app->make(ForumIdentity::class)->verified = false;
        $this->get($url)->assertNotFound();
    }

    public function test_moderation_checks_role_records_actions_and_blocks_moves_across_access_boundaries(): void
    {
        $board = $this->board();
        $private = $this->board('private', 'verified');
        $destination = $this->board('destination');
        $this->actingAs($this->member(), 'web');
        [$thread, $opening] = $this->publish();
        $this->patchJson("/admin/forum/threads/{$thread}", ['action' => 'lock', 'reason' => '測試'])->assertUnauthorized();
        $moderator = $this->admin('moderator');
        $this->actingAs($moderator, 'admin')->get('/admin/forum')->assertOk();
        $this->get("/admin/forum/threads/{$thread}")->assertOk()->assertSee('正文');
        $this->patchJson("/admin/forum/boards/{$board}", ['age_requirement' => 'verified', 'reason' => '測試'])->assertForbidden();
        $this->patchJson("/admin/forum/threads/{$thread}", [
            'action' => 'move', 'board_id' => $private, 'reason' => '不相容',
        ])->assertUnprocessable();

        foreach (['pin', 'unpin', 'lock', 'unlock', 'hide', 'restore', 'move'] as $action) {
            $this->patch("/admin/forum/threads/{$thread}", [
                'action' => $action, 'board_id' => $destination, 'reason' => '驗收操作',
            ])->assertRedirect('/admin/forum');
            $this->assertDatabaseHas('forum_moderation_logs', [
                'admin_id' => $moderator->id, 'action' => $action, 'target_type' => 'thread',
                'target_id' => $thread, 'reason' => '驗收操作',
            ]);
            if ($action === 'lock') {
                $this->postJson("/member/forum/general/threads/{$thread}/posts", ['content' => '鎖定回覆'])->assertForbidden();
            }
            if ($action === 'hide') {
                $this->get("/forum/general/{$thread}-topic")->assertNotFound();
            }
        }
        $this->assertDatabaseHas('forum_threads', ['id' => $thread, 'forum_board_id' => $destination]);
        foreach (['hide', 'restore'] as $action) {
            $this->patch("/admin/forum/threads/{$thread}/posts/{$opening}", ['action' => $action, 'reason' => '處理首篇'])
                ->assertRedirect("/admin/forum/threads/{$thread}");
            $this->assertDatabaseHas('forum_moderation_logs', ['action' => $action, 'target_type' => 'post', 'target_id' => $opening]);
        }
        $this->actingAs($this->admin('admin'), 'admin')->patch("/admin/forum/boards/{$board}", [
            'age_requirement' => 'verified', 'reason' => '更新限制',
        ])->assertRedirect('/admin/forum');
        $this->assertDatabaseHas('forum_boards', ['id' => $board, 'age_requirement' => 'verified']);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'change_age_requirement', 'target_type' => 'board', 'target_id' => $board]);
    }

    private function board(string $slug = 'general', string $age = 'none'): int
    {
        $category = DB::table('forum_categories')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'name' => $slug, 'slug' => $slug,
        ]);

        return DB::table('forum_boards')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'forum_category_id' => $category,
            'name' => $slug, 'slug' => $slug, 'age_requirement' => $age,
        ]);
    }

    private function publish(string $content = '正文'): array
    {
        $this->post('/member/forum/general/threads', ['title' => 'topic', 'content' => $content])->assertRedirect();
        $thread = DB::table('forum_threads')->sole();

        return [$thread->id, $thread->last_post_id];
    }

    private function member(string $status = 'active'): User
    {
        return User::query()->create([
            'name' => '測試會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => $status,
        ]);
    }

    private function admin(string $role): Admin
    {
        return Admin::query()->create([
            'name' => '測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active',
        ]);
    }
}
