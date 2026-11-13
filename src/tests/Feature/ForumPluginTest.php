<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumBoardRules\BoardRulesPlugin;
use B2BMarket\ForumCore\Events\ForumContentPublished;
use B2BMarket\ForumCore\Plugins\ForumPlugin;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\PluginPage;
use B2BMarket\ForumCore\Workbench\MockAdultVerification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumPluginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('packages/forum-core/workbench/bootstrap/MockAdultVerification.php');
        config(['forum.write_routes' => true, 'forum.rate_limit_store' => 'array', 'forum.plugins' => [
            BoardRulesPlugin::class, MockAdultVerification::class, DependentForumPlugin::class, IncompatibleForumPlugin::class,
        ]]);
        require base_path('vendor/b2bmarket/forum-core/routes/web.php');
        Route::getRoutes()->refreshNameLookups();
    }

    public function test_plugin_lifecycle_controls_sidebar_routes_navigation_and_audit(): void
    {
        $thread = $this->publish();
        $topic = "/forum/general/{$thread}-topic";
        $page = '/forum-plugins/b2bmarket/board-rules';
        $manage = '/admin/plugins/b2bmarket/board-rules';
        $this->get($page)->assertNotFound();
        $this->postJson($manage, ['action' => 'install'])->assertUnauthorized();
        $this->actingAs($this->admin('moderator'), 'admin')->postJson($manage, ['action' => 'install'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin, 'admin')->get('/admin/plugins')->assertOk()->assertSee('b2bmarket/board-rules');
        $this->manage('b2bmarket/board-rules', 'install');
        $this->get($page)->assertNotFound();
        $this->postJson($manage, ['action' => 'settings', 'settings' => ['board_slug' => 'general']])->assertUnprocessable();
        $this->manage('b2bmarket/board-rules', 'settings', ['board_slug' => 'general', 'message' => '<b>版規</b>', 'extra' => 'discard']);
        $this->manage('b2bmarket/board-rules', 'enable');
        $this->get($topic)->assertOk()->assertSee('<b>版規</b>')->assertDontSee('<b>版規</b>', false);
        $this->get($page)->assertOk();
        $this->get('/admin/forum')->assertOk()->assertSee('版規提示插件');
        $this->assertDatabaseHas('forum_plugin_logs', ['plugin_id' => 'b2bmarket/board-rules', 'action' => 'enable', 'admin_id' => $admin->id]);

        $this->postJson($manage, ['action' => 'uninstall'])->assertUnprocessable();
        $this->manage('b2bmarket/board-rules', 'disable');
        $this->get($topic)->assertOk()->assertDontSee('版規');
        $this->get($page)->assertNotFound();
        $settings = DB::table('forum_plugins')->where('id', 'b2bmarket/board-rules')->value('settings');
        $this->assertSame(['board_slug' => 'general', 'message' => '<b>版規</b>'], json_decode($settings, true));

        DB::table('forum_plugins')->where('id', 'b2bmarket/board-rules')->update(['version' => '0.9.0', 'enabled' => true]);
        $this->get($page)->assertNotFound();
        $this->manage('b2bmarket/board-rules', 'upgrade');
        $this->assertDatabaseHas('forum_plugins', ['id' => 'b2bmarket/board-rules', 'version' => '1.0.0', 'enabled' => false]);
        $this->assertSame($settings, DB::table('forum_plugins')->where('id', 'b2bmarket/board-rules')->value('settings'));
        $this->manage('b2bmarket/board-rules', 'uninstall');
        $this->assertDatabaseMissing('forum_plugins', ['id' => 'b2bmarket/board-rules']);
        $this->assertDatabaseHas('forum_plugin_logs', ['plugin_id' => 'b2bmarket/board-rules', 'action' => 'uninstall']);
    }

    public function test_dependency_and_core_compatibility_are_enforced(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->postJson('/admin/plugins/test/incompatible', ['action' => 'install'])->assertUnprocessable();
        $this->manage('test/dependent', 'install');
        $this->postJson('/admin/plugins/test/dependent', ['action' => 'enable'])->assertUnprocessable();
        $this->manage('b2bmarket/board-rules', 'install');
        $this->manage('b2bmarket/board-rules', 'enable');
        $this->manage('test/dependent', 'enable');
        $this->get('/forum-plugins/test/dependent')->assertOk();
        $this->manage('b2bmarket/board-rules', 'disable');
        $this->get('/forum-plugins/test/dependent')->assertNotFound();
    }

    public function test_publication_event_is_dispatched_after_commit_and_discarded_on_rollback(): void
    {
        $thread = $this->publish();
        Event::fake([ForumContentPublished::class]);
        $url = "/member/forum/general/threads/{$thread}/posts";

        DB::beginTransaction();
        $this->post($url, ['content' => '回滾測試'])->assertRedirect();
        Event::assertNotDispatched(ForumContentPublished::class);
        DB::rollBack();
        Event::assertNotDispatched(ForumContentPublished::class);

        $this->post($url, ['content' => '提交測試'])->assertRedirect();
        Event::assertDispatched(ForumContentPublished::class, fn (ForumContentPublished $event) => $event->threadId === $thread && ! $event->isOpeningPost);
        Event::assertDispatchedTimes(ForumContentPublished::class, 1);
    }

    public function test_verification_plugin_fails_closed_and_does_not_expose_restricted_content(): void
    {
        $thread = $this->publish();
        $topic = "/forum/general/{$thread}-topic";
        DB::table('forum_boards')->update(['age_requirement' => 'verified']);
        config(['forum.adult_verification_plugin' => 'workbench/adult-verification']);
        $this->actingAs($this->admin(), 'admin');
        $this->manage('workbench/adult-verification', 'install');
        $this->manage('workbench/adult-verification', 'enable');

        foreach (['failed' => 404, 'verified' => 200, 'revoked' => 404] as $result => $status) {
            $this->manage('workbench/adult-verification', 'settings', ['result' => $result]);
            $this->get($topic)->assertStatus($status);
        }
        $this->get("/forum/general/{$thread}-wrong")->assertNotFound();
        $this->manage('workbench/adult-verification', 'settings', ['result' => 'verified']);
        $this->manage('workbench/adult-verification', 'disable');
        $this->get($topic)->assertNotFound();
    }

    private function manage(string $id, string $action, array $settings = []): void
    {
        $this->post("/admin/plugins/{$id}", compact('action', 'settings'))->assertRedirect('/admin/plugins')->assertSessionHasNoErrors();
    }

    private function publish(): int
    {
        $category = DB::table('forum_categories')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'name' => '分類', 'slug' => 'category',
        ]);
        DB::table('forum_boards')->insert([
            'uuid' => Str::uuid()->toString(), 'forum_category_id' => $category, 'name' => '版面', 'slug' => 'general',
        ]);
        $this->actingAs(User::query()->create([
            'name' => '測試會員', 'email' => 'plugin-member@example.test', 'password' => Str::random(32), 'status' => 'active',
        ]), 'web');
        $this->post('/member/forum/general/threads', ['title' => 'topic', 'content' => '正文'])->assertRedirect();

        return DB::table('forum_threads')->sole()->id;
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::query()->create([
            'name' => '測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active',
        ]);
    }
}

class DependentForumPlugin implements PluginPage
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('test/dependent', '1.0.0', '^0.1', requires: ['b2bmarket/board-rules' => '^1.0']);
    }

    public function page(array $settings): string
    {
        return '依賴插件已啟用';
    }
}

class IncompatibleForumPlugin implements ForumPlugin
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('test/incompatible', '1.0.0', '^99.0');
    }
}
