<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\ForumPermissions;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_PERMISSION_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_d3_test_20261126', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
    }

    public function test_only_super_admin_can_manage_permissions_and_groups_never_grant_admin_roles(): void
    {
        $this->getJson('/admin/forum/permissions')->assertUnauthorized();
        $this->asMember($this->member())->postJson('/admin/forum/permissions/groups', $this->groupData())->assertUnauthorized();
        foreach (['moderator', 'admin'] as $role) {
            $this->actingAs($this->admin($role), 'admin')->getJson('/admin/forum/permissions')->assertForbidden();
            $this->postJson('/admin/forum/permissions/groups', $this->groupData())->assertForbidden();
            $this->postJson('/admin/forum/permissions/members', ['user_id' => 1])->assertForbidden();
            $this->postJson('/admin/forum/permissions/boards/1', ['group_id' => 1])->assertForbidden();
            $this->postJson('/admin/forum/permissions/moderators', ['admin_id' => 1, 'all_boards' => 1])->assertForbidden();
        }
        $this->asSuper()->get('/admin/forum/permissions')->assertOk()->assertSee('群組與版面權限');
        $data = $this->groupData();
        $data['permissions']['super_admin'] = true;
        $this->postJson('/admin/forum/permissions/groups', $data)->assertUnprocessable();
        $guest = DB::table('forum_groups')->where('slug', 'guest')->sole();
        $this->patchJson('/admin/forum/permissions/groups/'.$guest->id, array_replace($this->groupData(), ['slug' => 'guest']))->assertUnprocessable();
        $this->assertDatabaseCount('forum_groups', 2);
        $this->assertDatabaseCount('forum_moderation_logs', 0);
    }

    public function test_primary_group_controls_all_write_actions_and_preview_without_changing_ownership(): void
    {
        $member = $this->member();
        $thread = $this->thread($member, '本人主題');
        $group = $this->group(['create' => false, 'edit' => false, 'react' => false, 'subscribe' => false, 'report' => false]);
        $this->assign($member, $group->id);
        $this->asMember($member)->get('/forum/general')->assertOk()->assertDontSee('id="new-thread"', false);
        $this->postJson('/member/forum/general/threads', ['title' => '不允許', 'content' => '內容'])->assertForbidden();
        $posts = '/member/forum/general/threads/'.$thread->id.'/posts';
        $this->post($posts, ['content' => '仍可回覆'])->assertRedirect();
        $this->patchJson($posts.'/'.$thread->last_post_id, ['content' => '編輯'])->assertForbidden();
        $this->deleteJson($posts.'/'.$thread->last_post_id)->assertForbidden();
        $this->postJson('/member/forum/engagement/'.$thread->id.'/reaction', ['reaction' => 'LIKE', 'enabled' => 1])->assertForbidden();
        $this->postJson('/member/forum/engagement/'.$thread->id.'/subscription', ['enabled' => 1])->assertForbidden();
        $this->postJson('/member/forum/engagement/'.$thread->id.'/report', ['reason' => '測試'])->assertForbidden();
        $this->postJson('/member/forum/editor/general/preview', ['content' => '預覽'])->assertForbidden();
        $this->postJson('/member/forum/editor/general/preview', ['thread_id' => $thread->id, 'content' => '回覆預覽'])->assertOk();
        $this->postJson('/member/forum/editor/general/preview', ['thread_id' => $thread->id, 'post_id' => $thread->last_post_id, 'content' => '編輯預覽'])->assertForbidden();
        $this->assign($member, null);
        $this->asMember($member)->post('/member/forum/general/threads', ['title' => '恢復預設', 'content' => '內容'])->assertRedirect();
        $this->asMember($this->member())->patchJson($posts.'/'.$thread->last_post_id, ['content' => '越權'])->assertNotFound();
        $this->assertDatabaseHas('forum_posts', ['id' => $thread->last_post_id, 'content' => '原始正文', 'user_id' => $member->id]);
    }

    public function test_board_can_grant_a_private_board_to_an_otherwise_denied_group(): void
    {
        $author = $this->member();
        $member = $this->member();
        $thread = $this->thread($author, '群組專屬內容');
        $group = $this->group(['view' => false]);
        $this->assign($member, $group->id);
        $default = DB::table('forum_groups')->where('slug', 'member')->value('id');
        $this->board($thread->forum_board_id, $default, $this->flags(['view' => false]));
        $this->board($thread->forum_board_id, $group->id, $this->flags());
        DB::table('forum_boards')->where('id', $thread->forum_board_id)->update(['minimum_role' => 'member']);
        $this->asMember($member)->get('/forum/general')->assertOk()->assertSee('群組專屬內容');
        $this->get('/forum/marketplace')->assertNotFound();
        $this->asMember($author)->get('/forum/general')->assertNotFound();
        $this->guest();
        $this->get('/forum/general')->assertNotFound();
        $this->asMember($member)->patchJson('/member/forum/general/threads/'.$thread->id.'/posts/'.$thread->last_post_id, ['content' => '越權編輯'])->assertNotFound();
        $this->post('/member/forum/general/threads', ['title' => '可在指定版面發文', 'content' => '內容'])->assertRedirect();
    }

    public function test_guest_acl_revocation_removes_cached_portal_search_announcements_and_canonical_redirect(): void
    {
        $thread = $this->thread($this->member(), '私密權限驗收');
        DB::table('forum_threads')->where('id', $thread->id)->update(['thread_type' => 'ANNOUNCEMENT']);
        $this->guest();
        $this->get('/')->assertOk()->assertSee('私密權限驗收');
        $guest = DB::table('forum_groups')->where('slug', 'guest')->sole();
        $this->board($thread->forum_board_id, $guest->id, array_fill_keys(array_keys(ForumPermissions::ABILITIES), false));
        $this->guest();
        $this->get('/')->assertOk()->assertDontSee('私密權限驗收');
        $this->get('/forum/general')->assertNotFound();
        $this->get('/forum/general/'.$thread->id.'-wrong')->assertNotFound();
        $this->get('/search?q=私密權限驗收')->assertOk()->assertViewHas('threads', fn ($threads) => $threads->getCollection()->isEmpty());
        $this->get('/announcements')->assertOk()->assertDontSee('私密權限驗收');
        $this->asMember($this->member())->get('/forum/general/'.$thread->id.'-'.$thread->slug)->assertOk()->assertSee('noindex, nofollow');
    }

    public function test_member_portal_cache_is_separated_from_guest_and_disabled_group_fails_closed(): void
    {
        $member = $this->member();
        $thread = $this->thread($member, '群組隔離驗收');
        $this->guest();
        $this->get('/')->assertOk()->assertSee('群組隔離驗收');
        $group = $this->group();
        $this->assign($member, $group->id);
        $this->asMember($member)->get('/')->assertOk()->assertSee('群組隔離驗收');
        $this->board($thread->forum_board_id, $group->id, $this->flags(['view' => false]));
        $this->asMember($member)->get('/')->assertOk()->assertDontSee('群組隔離驗收');
        $this->get('/forum/general')->assertNotFound();
        $this->guest();
        $this->get('/')->assertOk()->assertSee('群組隔離驗收');
        $this->asSuper()->patch('/admin/forum/permissions/groups/'.$group->id, array_replace($this->groupData(), ['name' => $group->name, 'slug' => $group->slug, 'is_active' => 0, 'revision' => $group->revision]))->assertRedirect();
        $this->asMember($member)->get('/forum')->assertOk()->assertDontSee('一般交流');
        $this->assertDatabaseCount('forum_group_members', 1);
    }

    public function test_scoped_moderator_cannot_read_or_change_other_boards_threads_posts_or_reports(): void
    {
        $member = $this->member();
        $inside = $this->thread($member, '可管理主題');
        $outside = $this->thread($member, '範圍外主題', 'marketplace');
        $moderator = $this->admin('moderator');
        $this->asSuper()->post('/admin/forum/permissions/moderators', ['admin_id' => $moderator->id, 'all_boards' => 0, 'board_ids' => [$inside->forum_board_id], 'reason' => '分配版主'])->assertRedirect();
        $insideReport = $this->report($inside, $member, '範圍內檢舉');
        $insidePostReport = $this->report($inside, $member, '範圍內貼文檢舉', 'post');
        $outsideReport = $this->report($outside, $member, '範圍外檢舉', 'post');
        $this->actingAs($moderator, 'admin')->get('/admin/forum')->assertOk()->assertSee('可管理主題')->assertDontSee('範圍外主題');
        $this->get('/admin/forum/threads/'.$outside->id)->assertNotFound();
        $this->patchJson('/admin/forum/threads/'.$outside->id, ['action' => 'pin', 'reason' => '越權'])->assertNotFound();
        $this->patchJson('/admin/forum/threads/'.$outside->id.'/posts/'.$outside->last_post_id, ['action' => 'hide', 'reason' => '越權'])->assertNotFound();
        $this->get('/admin/forum/reports')->assertOk()->assertSee('範圍內檢舉')->assertSee('範圍內貼文檢舉')->assertDontSee('範圍外檢舉');
        $this->patchJson('/admin/forum/reports/'.$outsideReport, ['status' => 'resolved', 'reason' => '越權'])->assertNotFound();
        $this->patch('/admin/forum/reports/'.$insideReport, ['status' => 'resolved', 'reason' => '處理'])->assertRedirect();
        $this->patch('/admin/forum/reports/'.$insidePostReport, ['status' => 'resolved', 'reason' => '處理'])->assertRedirect();
        $this->postJson('/admin/forum/permissions/moderators', ['admin_id' => $moderator->id, 'all_boards' => 1, 'reason' => '自行提升'])->assertForbidden();
        $this->patch('/admin/forum/threads/'.$inside->id, ['action' => 'pin', 'reason' => '置頂'])->assertRedirect();
        $this->patchJson('/admin/forum/threads/'.$inside->id, ['action' => 'move', 'board_id' => $outside->forum_board_id, 'reason' => '移動'])->assertNotFound();
        $this->assertDatabaseHas('forum_reports', ['id' => $outsideReport, 'status' => 'open']);
        $this->assertDatabaseHas('forum_threads', ['id' => $outside->id, 'is_pinned' => false]);
    }

    public function test_moves_cannot_broaden_audience_and_stale_permission_forms_do_not_overwrite_updates(): void
    {
        $thread = $this->thread($this->member(), '不可公開搬移');
        $guest = DB::table('forum_groups')->where('slug', 'guest')->sole();
        $this->board($thread->forum_board_id, $guest->id, array_fill_keys(array_keys(ForumPermissions::ABILITIES), false));
        $destination = DB::table('forum_boards')->where('slug', 'marketplace')->value('id');
        $this->asSuper()->patchJson('/admin/forum/threads/'.$thread->id, ['action' => 'move', 'board_id' => $destination, 'reason' => '權限不同'])->assertUnprocessable();
        $this->postJson('/admin/forum/permissions/boards/'.$thread->forum_board_id, ['group_id' => $guest->id, 'mode' => 'inherit', 'revision' => 0, 'reason' => '過時更新', 'permissions' => $this->flags()])->assertUnprocessable();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'forum_board_id' => $thread->forum_board_id]);
        $this->assertDatabaseHas('forum_board_permissions', ['forum_board_id' => $thread->forum_board_id, 'forum_group_id' => $guest->id]);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'permissions.board']);
        $group = $this->group();
        $this->patchJson('/admin/forum/permissions/groups/'.$group->id, array_replace($this->groupData(), ['slug' => $group->slug, 'revision' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertDatabaseHas('forum_groups', ['id' => $group->id, 'revision' => 1]);
    }

    public function test_permissions_never_bypass_age_or_read_only_and_revoked_subscribers_receive_no_new_notice(): void
    {
        $author = $this->member();
        $subscriber = $this->member();
        $thread = $this->thread($author, '訂閱權限撤回');
        $this->asMember($subscriber)->post('/member/forum/engagement/'.$thread->id.'/subscription', ['enabled' => 1])->assertRedirect();
        $group = $this->group(['view' => false]);
        $this->assign($subscriber, $group->id);
        $this->asMember($author)->post('/member/forum/general/threads/'.$thread->id.'/posts', ['content' => '新的回覆'])->assertRedirect();
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $subscriber->id]);
        $this->asMember($subscriber)->get('/member/forum/subscriptions')->assertOk()->assertDontSee('訂閱權限撤回');
        $this->post('/member/forum/engagement/'.$thread->id.'/subscription', ['enabled' => 0])->assertRedirect();
        $this->assertDatabaseMissing('forum_thread_subscriptions', ['user_id' => $subscriber->id]);
        $this->assign($subscriber, null);
        $this->asMember($subscriber)->postJson('/member/forum/official/threads', ['title' => '不能寫入', 'content' => '內容'])->assertForbidden();
        DB::table('forum_boards')->where('slug', 'general')->update(['age_requirement' => 'verified']);
        $this->get('/forum/general')->assertNotFound();
    }

    private function flags(array $overrides = []): array
    {
        return array_replace(array_fill_keys(array_keys(ForumPermissions::ABILITIES), true), $overrides);
    }

    private function groupData(array $overrides = []): array
    {
        return ['name' => '測試群組', 'slug' => 'g-'.Str::lower(Str::random(8)), 'is_active' => 1, 'revision' => 0, 'permissions' => $this->flags($overrides), 'reason' => '權限測試'];
    }

    private function asSuper(): self
    {
        Auth::guard('web')->logout();

        return $this->actingAs($this->admin('super_admin'), 'admin');
    }

    private function asMember(User $member): self
    {
        Auth::guard('admin')->logout();

        return $this->actingAs($member, 'web');
    }

    private function guest(): void
    {
        Auth::guard('web')->logout();
        Auth::guard('admin')->logout();
    }

    private function member(): User
    {
        return User::query()->create(['name' => 'D3 測試會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
    }

    private function admin(string $role): Admin
    {
        return Admin::query()->create(['name' => 'D3 管理測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }

    private function group(array $flags = []): object
    {
        $data = $this->groupData($flags);
        $this->asSuper()->post('/admin/forum/permissions/groups', $data)->assertRedirect();

        return DB::table('forum_groups')->where('slug', $data['slug'])->sole();
    }

    private function assign(User $user, ?int $group): void
    {
        $this->asSuper()->post('/admin/forum/permissions/members', ['user_id' => $user->id, 'group_id' => $group, 'reason' => '調整群組'])->assertRedirect();
    }

    private function board(int $board, int $group, array $flags): void
    {
        $this->asSuper()->post('/admin/forum/permissions/boards/'.$board, ['group_id' => $group, 'mode' => 'override', 'revision' => DB::table('forum_boards')->where('id', $board)->value('permissions_revision'), 'reason' => '版面權限', 'permissions' => $flags])->assertRedirect();
    }

    private function thread(User $user, string $title, string $board = 'general'): object
    {
        $this->asMember($user)->post('/member/forum/'.$board.'/threads', ['title' => $title, 'content' => '原始正文'])->assertRedirect();

        return DB::table('forum_threads')->where('title', $title)->sole();
    }

    private function report(object $thread, User $member, string $reason, string $type = 'thread'): int
    {
        return DB::table('forum_reports')->insertGetId(['user_id' => $member->id, 'reportable_type' => $type, 'reportable_id' => $type === 'thread' ? $thread->id : $thread->last_post_id, 'reason' => $reason, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    }
}
