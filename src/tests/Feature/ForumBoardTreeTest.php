<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Models\ForumBoard;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ForumBoardTreeTest extends TestCase
{
    use RefreshDatabase;

    private Admin $operator;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_D32_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_d32_test_20261126', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array', 'forum-dashboard.snapshot_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
        $this->operator = Admin::create(['name' => '階層測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
    }

    public function test_only_super_admin_can_manage_categories_and_boards_and_preserves_existing_urls(): void
    {
        $this->getJson('/admin/forum/boards')->assertUnauthorized();
        foreach (['moderator', 'admin'] as $role) {
            $admin = Admin::create(['name' => $role, 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
            $this->actingAs($admin, 'admin')->getJson('/admin/forum/boards')->assertForbidden();
            $this->postJson('/admin/forum/boards', [])->assertForbidden();
            $this->postJson('/admin/forum/categories', [])->assertForbidden();
        }
        $root = $this->createBoard('tree-root');
        $child = $this->createBoard('tree-child', $root->id);
        $second = $this->createBoard('tree-second', $child->id);
        $third = $this->createBoard('tree-third', $second->id);
        $this->actingAs($this->operator, 'admin')->get('/admin/forum/boards?board_id='.$third->id)->assertOk()->assertSee('tree-third');
        $this->guest();
        $this->get('/forum')->assertOk()->assertSeeInOrder(['tree-root', 'tree-child', 'tree-second', 'tree-third']);
        $this->get('/forum/tree-child')->assertOk()->assertSee('tree-second')->assertSee('tree-root');
        $author = $this->member();
        $thread = $this->thread($author, 'tree-third', '保留原網址');
        $url = '/forum/tree-third/'.$thread->id.'-'.$thread->slug;
        $originalCategory = $root->forum_category_id;
        $otherCategory = DB::table('forum_categories')->where('id', '<>', $originalCategory)->value('id');
        $this->updateBoard($root, ['forum_category_id' => $otherCategory])->assertRedirect();
        $this->assertDatabaseHas('forum_boards', ['id' => $third->id, 'forum_category_id' => $otherCategory, 'parent_id' => $second->id]);
        $this->guest();
        $this->get($url)->assertOk()->assertSeeInOrder(['tree-root', 'tree-child', 'tree-second', 'tree-third', '保留原網址']);
        $this->updateBoard($third->fresh(), ['slug' => 'changed-slug'])->assertUnprocessable();
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'structure.board', 'target_id' => $root->id]);
    }

    public function test_cycles_depth_and_stale_structure_updates_are_rejected_atomically(): void
    {
        $root = $this->createBoard('cycle-root');
        $child = $this->createBoard('cycle-child', $root->id);
        $this->updateBoard($root, ['parent_id' => $child->id])->assertUnprocessable();
        $this->updateBoard($child, ['parent_id' => $child->id])->assertUnprocessable();
        $revision = $this->revision();
        $this->updateBoard($child, ['name' => '新版名稱'])->assertRedirect();
        $this->updateBoard($child->fresh(), ['name' => '過期修改', 'revision' => $revision])->assertConflict();
        $this->assertDatabaseHas('forum_boards', ['id' => $child->id, 'name' => '新版名稱']);
        $parent = $child;
        for ($depth = 2; $depth <= ForumBoardTree::MAX_DEPTH; $depth++) {
            $parent = $this->createBoard('depth-'.$depth, $parent->id);
        }
        $this->actingAs($this->operator, 'admin')->postJson('/admin/forum/boards', $this->boardData(['slug' => 'too-deep', 'parent_id' => $parent->id, 'forum_category_id' => $root->forum_category_id]))->assertUnprocessable();
        $this->assertDatabaseMissing('forum_boards', ['slug' => 'too-deep']);
        $this->assertDatabaseHas('forum_boards', ['id' => $root->id, 'parent_id' => null]);
    }

    public function test_inherited_read_denial_requires_explicit_independence_and_never_leaks_private_ancestor_name(): void
    {
        $root = $this->createBoard('private-ancestor', null, ['name' => '不可洩漏的上層名稱']);
        $child = $this->createBoard('independent-child', $root->id);
        $grandchild = $this->createBoard('independent-grandchild', $child->id);
        $guestGroup = DB::table('forum_groups')->where('slug', 'guest')->value('id');
        $this->override($root, $guestGroup, ['view' => false]);
        $this->override($child, $guestGroup, ['view' => true]);
        $this->guest();
        $this->get('/forum/independent-child')->assertNotFound();
        $this->updateBoard($child, ['independent_permissions' => true])->assertRedirect();
        $this->guest();
        $this->get('/forum/independent-grandchild')->assertOk()->assertSee('independent-child')->assertDontSee('不可洩漏的上層名稱');
        $this->get('/forum')->assertOk()->assertSee('independent-child')->assertDontSee('不可洩漏的上層名稱');
        $thread = $this->thread($this->member(), 'independent-grandchild', '獨立版面主題');
        $this->guest();
        $this->get('/forum/independent-grandchild/'.$thread->id.'-'.$thread->slug)->assertOk()->assertDontSee('不可洩漏的上層名稱');
    }

    public function test_write_permissions_inherit_and_can_be_overridden_without_bypassing_ownership(): void
    {
        $root = $this->createBoard('write-root');
        $child = $this->createBoard('write-child', $root->id);
        $memberGroup = DB::table('forum_groups')->where('slug', 'member')->value('id');
        $this->override($root, $memberGroup, ['create' => false]);
        $author = $this->member();
        $this->actingAs($author, 'web')->postJson('/member/forum/write-child/threads', ['title' => '不能寫入', 'content' => '正文'])->assertForbidden();
        $this->override($child, $memberGroup, ['create' => true]);
        $thread = $this->thread($author, 'write-child', '獨立發文權限');
        $this->actingAs($this->member(), 'web')->patchJson('/member/forum/write-child/threads/'.$thread->id.'/posts/'.$thread->last_post_id, ['content' => '越權'])->assertNotFound();
        $this->assertDatabaseHas('forum_posts', ['id' => $thread->last_post_id, 'user_id' => $author->id, 'content' => '原始正文']);
    }

    public function test_homepage_visibility_and_depth_do_not_change_direct_access_but_disable_blocks_entire_branch(): void
    {
        $root = $this->createBoard('display-root');
        $child = $this->createBoard('display-child', $root->id);
        $grandchild = $this->createBoard('display-grandchild', $child->id);
        $thread = $this->thread($this->member(), 'display-grandchild', '分支公開文章');
        $this->guest();
        $this->get('/')->assertOk()->assertSee('分支公開文章');
        $this->updateBoard($root, ['index_depth' => 0])->assertRedirect();
        $this->guest();
        $this->get('/forum')->assertSee('display-root')->assertDontSee('display-child')->assertDontSee('display-grandchild');
        $this->get('/forum/display-child')->assertOk()->assertSee('display-grandchild');
        $this->updateBoard($root->fresh(), ['index_depth' => 3, 'show_on_index' => false])->assertRedirect();
        $this->guest();
        $this->get('/forum')->assertDontSee('display-root')->assertDontSee('display-grandchild');
        $this->get('/forum/display-grandchild')->assertOk();
        $this->updateBoard($root->fresh(), ['is_active' => false])->assertRedirect();
        $this->guest();
        $this->get('/forum/display-grandchild/'.$thread->id.'-wrong')->assertNotFound();
        $this->get('/')->assertDontSee('分支公開文章');
        $this->get('/search?q=分支公開文章')->assertViewHas('threads', fn ($threads) => $threads->isEmpty());
        $this->actingAs($this->member(), 'web')->postJson('/member/forum/display-grandchild/threads', ['title' => '越權', 'content' => '正文'])->assertNotFound();
    }

    public function test_ancestor_age_gate_applies_to_independent_children_and_safe_rendering(): void
    {
        $root = $this->createBoard('adult-root');
        $child = $this->createBoard('adult-child', $root->id, ['independent_permissions' => true]);
        $author = $this->member();
        $thread = $this->thread($author, 'adult-child', '繼承年齡測試');
        DB::table('forum_posts')->where('id', $thread->last_post_id)->update(['content' => '![圖片](https://example.test/private.png)']);
        $this->updateBoard($root, ['age_requirement' => 'declared'])->assertRedirect();
        $this->guest();
        $this->get('/forum/adult-child')->assertNotFound();
        $this->actingAs($author, 'web')->post('/member/forum/age-declaration', ['adult' => 1])->assertRedirect();
        $this->get('/forum/adult-child/'.$thread->id.'-'.$thread->slug)->assertOk()->assertSee('noindex, nofollow')->assertDontSee('src="https://example.test/private.png"', false);
        $this->postJson('/member/forum/editor/adult-child/preview', ['content' => '![圖片](https://example.test/private.png)'])->assertOk()->assertJsonPath('html', fn ($html) => ! str_contains($html, '<img'));
        $this->get('/search?q=繼承年齡測試')->assertViewHas('threads', fn ($threads) => $threads->isEmpty());
    }

    public function test_moderator_descendants_are_opt_in_and_follow_branch_moves_without_stale_dashboard_counts(): void
    {
        $root = $this->createBoard('moderated-root');
        $child = $this->createBoard('moderated-child', $root->id);
        $thread = $this->thread($this->member(), 'moderated-child', '版主範圍文章');
        $moderator = Admin::create(['name' => '版主', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'moderator', 'status' => 'active']);
        $scope = ['admin_id' => $moderator->id, 'all_boards' => 0, 'board_ids' => [$root->id], 'reason' => '階層範圍'];
        $this->actingAs($this->operator, 'admin')->post('/admin/forum/permissions/moderators', $scope)->assertRedirect();
        $this->actingAs($moderator, 'admin')->get('/admin/forum/threads/'.$thread->id)->assertNotFound();
        $this->actingAs($this->operator, 'admin')->post('/admin/forum/permissions/moderators', $scope + ['include_descendants' => 1])->assertRedirect();
        $this->actingAs($moderator, 'admin')->get('/admin/forum/threads/'.$thread->id)->assertOk();
        $this->get('/admin/dashboard')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['threads'] === 1);
        $this->updateBoard($child, ['parent_id' => null])->assertRedirect();
        $this->actingAs($moderator, 'admin')->get('/admin/forum/threads/'.$thread->id)->assertNotFound();
        $this->get('/admin/dashboard')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['threads'] === 0);
    }

    public function test_parent_acl_revocation_stops_notifications_for_subscribed_child_threads(): void
    {
        $root = $this->createBoard('notify-root');
        $child = $this->createBoard('notify-child', $root->id);
        $author = $this->member();
        $subscriber = $this->member();
        $thread = $this->thread($author, 'notify-child', '階層通知測試');
        $this->actingAs($subscriber, 'web')->post('/member/forum/engagement/'.$thread->id.'/subscription', ['enabled' => 1])->assertRedirect();
        $groupId = DB::table('forum_groups')->insertGetId(['name' => '作者群組', 'slug' => 'author', 'permissions' => json_encode(array_fill_keys(array_keys(ForumPermissions::ABILITIES), true)), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('forum_group_members')->insert(['user_id' => $author->id, 'forum_group_id' => $groupId]);
        $this->override($root, DB::table('forum_groups')->where('slug', 'member')->value('id'), ['view' => false]);
        $this->actingAs($author, 'web')->post('/member/forum/notify-child/threads/'.$thread->id.'/posts', ['content' => '新回覆'])->assertRedirect();
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $subscriber->id]);
        $this->actingAs($subscriber, 'web')->get('/member/forum/subscriptions')->assertDontSee('階層通知測試');
    }

    public function test_thread_move_compares_inherited_age_floor_not_only_local_board_settings(): void
    {
        $root = $this->createBoard('move-adult-root', null, ['age_requirement' => 'declared']);
        $child = $this->createBoard('move-adult-child', $root->id);
        $thread = $this->thread($this->member(), 'general', '不能擴大閱讀對象');
        $this->actingAs($this->operator, 'admin')->patchJson('/admin/forum/threads/'.$thread->id, ['action' => 'move', 'board_id' => $child->id, 'reason' => '測試限制'])->assertUnprocessable();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'forum_board_id' => $thread->forum_board_id]);
    }

    public function test_index_queries_remain_bounded_when_many_child_boards_are_added(): void
    {
        $root = $this->createBoard('query-root');
        for ($i = 0; $i < 30; $i++) {
            $board = new ForumBoard;
            $board->forceFill(['uuid' => Str::uuid()->toString(), 'forum_category_id' => $root->forum_category_id, 'parent_id' => $root->id, 'name' => '查詢子版面'.$i, 'slug' => 'query-child-'.$i])->save();
        }
        $this->guest();
        DB::enableQueryLog();
        $this->get('/forum')->assertOk()->assertSee('查詢子版面29');
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(12, count($queries), '版面階層不可逐版面查詢資料庫。');
    }

    public function test_category_creation_sorting_and_disable_control_all_child_boards(): void
    {
        $this->actingAs($this->operator, 'admin')->post('/admin/forum/categories', ['name' => '新增分類', 'slug' => 'new-category', 'sort_order' => 2, 'is_active' => 1, 'revision' => $this->revision(), 'reason' => '新增分類'])->assertRedirect();
        $category = DB::table('forum_categories')->where('slug', 'new-category')->sole();
        $root = $this->createBoard('category-root', null, ['forum_category_id' => $category->id]);
        $this->createBoard('category-child', $root->id, ['forum_category_id' => $category->id, 'independent_permissions' => true]);
        $this->actingAs($this->operator, 'admin')->patch('/admin/forum/categories/'.$category->id, ['name' => '停用的分類', 'slug' => 'new-category', 'sort_order' => 5, 'is_active' => 0, 'revision' => $this->revision(), 'reason' => '停用分類'])->assertRedirect();
        $this->guest();
        $this->get('/forum')->assertDontSee('category-child')->assertDontSee('停用的分類');
        $this->get('/forum/category-child')->assertNotFound();
        $this->assertDatabaseHas('forum_categories', ['id' => $category->id, 'sort_order' => 5, 'is_active' => false]);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'structure.category', 'target_id' => $category->id]);
    }

    public function test_legacy_age_and_review_forms_invalidate_an_open_structure_editor(): void
    {
        $root = $this->createBoard('concurrency-root');
        $revision = $this->revision();
        $this->actingAs($this->operator, 'admin')->patch('/admin/forum/boards/'.$root->id, ['age_requirement' => 'declared', 'reason' => '年齡設定'])->assertRedirect();
        $this->updateBoard($root, ['revision' => $revision])->assertConflict();
        $root->refresh();
        $revision = $this->revision();
        $this->actingAs($this->operator, 'admin')->patch('/admin/forum/review-boards/'.$root->id, ['requires_review' => 1, 'reason' => '送審設定'])->assertRedirect();
        $this->updateBoard($root, ['revision' => $revision])->assertConflict();
        $this->assertDatabaseHas('forum_boards', ['id' => $root->id, 'age_requirement' => 'declared', 'requires_review' => true]);
    }

    public function test_parent_foreign_key_prevents_deleting_a_board_with_children(): void
    {
        $root = $this->createBoard('fk-root');
        $this->createBoard('fk-child', $root->id);
        $this->expectException(QueryException::class);
        DB::table('forum_boards')->where('id', $root->id)->delete();
    }

    private function createBoard(string $slug, ?int $parent = null, array $extra = []): ForumBoard
    {
        $this->actingAs($this->operator, 'admin')->postJson('/admin/forum/boards', $this->boardData($extra + ['slug' => $slug, 'name' => $slug, 'parent_id' => $parent]))->assertRedirect();

        return ForumBoard::where('slug', $slug)->sole();
    }

    private function updateBoard(ForumBoard $board, array $changes): TestResponse
    {
        return $this->actingAs($this->operator, 'admin')->patchJson('/admin/forum/boards/'.$board->id.'/structure', array_replace($this->boardData($board->getAttributes()), ['revision' => $this->revision()], $changes));
    }

    private function boardData(array $extra = []): array
    {
        return array_replace(['name' => '測試版面', 'slug' => 'test-board', 'description' => null, 'forum_category_id' => DB::table('forum_categories')->first()->id,
            'parent_id' => null, 'sort_order' => 0, 'is_active' => true, 'is_read_only' => false, 'requires_review' => false,
            'minimum_role' => 'guest', 'age_requirement' => 'none', 'independent_permissions' => false, 'show_on_index' => true,
            'index_depth' => 3, 'children_layout' => 'list', 'revision' => $this->revision(), 'reason' => '階層功能測試'], $extra);
    }

    private function revision(): int
    {
        return (int) (DB::table('forum_settings')->where('key', 'structure')->value('revision') ?? 0);
    }

    private function override(ForumBoard $board, int $group, array $flags): void
    {
        $guest = DB::table('forum_groups')->where('id', $group)->value('slug') === 'guest';
        $base = array_fill_keys(array_keys(ForumPermissions::ABILITIES), ! $guest);
        $base['view'] = true;
        $this->actingAs($this->operator, 'admin')->post('/admin/forum/permissions/boards/'.$board->id, ['group_id' => $group, 'mode' => 'override', 'revision' => $board->fresh()->permissions_revision, 'permissions' => array_replace($base, $flags), 'reason' => '階層權限測試'])->assertRedirect();
    }

    private function member(): User
    {
        return User::create(['name' => '階層會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
    }

    private function thread(User $author, string $board, string $title): object
    {
        Auth::guard('admin')->logout();
        $this->actingAs($author, 'web')->post('/member/forum/'.$board.'/threads', ['title' => $title, 'content' => '原始正文'])->assertRedirect();

        return DB::table('forum_threads')->where('title', $title)->sole();
    }

    private function guest(): void
    {
        Auth::guard('admin')->logout();
        Auth::guard('web')->logout();
    }
}
