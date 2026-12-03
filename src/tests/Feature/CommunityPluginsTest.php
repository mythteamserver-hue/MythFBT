<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Community\DecorationCatalog;
use App\Services\Community\MemberCards;
use App\Services\Community\MemberCardsPlugin;
use App\Services\Community\SecondaryBannerPlugin;
use B2BMarket\ForumCore\Plugins\PluginLifecycle;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommunityPluginsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
        $this->actingAs(Admin::create(['name' => '插件測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']), 'admin');
    }

    public function test_plugins_are_available_but_not_automatically_installed(): void
    {
        $plugins = app(PluginRegistry::class)->all();
        $this->assertArrayHasKey(MemberCardsPlugin::ID, $plugins);
        $this->assertArrayHasKey(SecondaryBannerPlugin::ID, $plugins);
        $this->assertDatabaseCount('forum_plugins', 0);
        $this->get('/admin/forum/member-cards')->assertNotFound();
        $this->get('/admin/forum/appearance')->assertOk()->assertDontSee('secondary-banner-upload', false);
        $this->assertSame([], app(MemberCards::class)->cards([1]));
    }

    public function test_official_board_art_is_linked_to_board_and_obeys_plugin_state(): void
    {
        $lifecycle = app(PluginLifecycle::class);
        $lifecycle->apply(SecondaryBannerPlugin::ID, 'install', []);
        $lifecycle->apply(SecondaryBannerPlugin::ID, 'enable', []);
        DB::table('forum_boards')->where('slug', 'official')->update(['icon' => 'official-announcement']);
        $this->get('/forum')->assertOk()->assertSee('data-forum-board-art', false)->assertSee('官方公告版塊圖牌')->assertSee('width="250"', false);
        $url = '/extensions/b2bmarket/secondary-banner/board-art/official-announcement';
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/extensions/b2bmarket/secondary-banner/board-art/unknown')->assertNotFound();
        $lifecycle->apply(SecondaryBannerPlugin::ID, 'disable', []);
        $this->get('/forum')->assertOk()->assertDontSee('data-forum-board-art', false)->assertSee('官方公告');
        $this->get($url)->assertNotFound();
        $this->assertDatabaseHas('forum_boards', ['slug' => 'official', 'icon' => 'official-announcement']);
    }

    public function test_install_enable_disable_and_uninstall_preserve_business_settings(): void
    {
        $lifecycle = app(PluginLifecycle::class);
        foreach ([MemberCardsPlugin::ID, SecondaryBannerPlugin::ID] as $id) {
            $lifecycle->apply($id, 'install', []);
            $lifecycle->apply($id, 'enable', []);
        }
        $this->get('/admin/forum/member-cards')->assertOk();
        $this->get('/admin/forum/appearance')->assertOk()->assertSee('secondary-banner-upload', false);
        DB::table('forum_settings')->insert(['key' => 'member_cards', 'value' => '{"enabled":true}', 'revision' => 4, 'updated_at' => now()]);
        foreach ([MemberCardsPlugin::ID, SecondaryBannerPlugin::ID] as $id) {
            $lifecycle->apply($id, 'disable', []);
            $lifecycle->apply($id, 'uninstall', []);
        }
        $this->get('/admin/forum/member-cards')->assertNotFound();
        $this->get('/admin/forum/appearance')->assertOk()->assertDontSee('secondary-banner-upload', false);
        $this->assertDatabaseHas('forum_settings', ['key' => 'member_cards', 'revision' => 4]);
        $this->assertDatabaseCount('forum_plugins', 0);
    }

    public function test_builtin_medals_and_nameplates_validate_kind_and_survive_disable(): void
    {
        $lifecycle = app(PluginLifecycle::class);
        $lifecycle->apply(MemberCardsPlugin::ID, 'install', []);
        $lifecycle->apply(MemberCardsPlugin::ID, 'enable', []);
        $member = User::create(['name' => '素材會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $cards = app(MemberCards::class);
        $data = ['name' => '初心之星', 'kind' => 'badge', 'color' => '#173b64', 'background' => '#e8f2fa', 'sort_order' => 0, 'is_active' => 1, 'builtin_asset' => 'star', 'reason' => '素材驗收'];
        $this->post('/admin/forum/member-cards/decorations', $data)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('forum_decorations')->value('id');
        $cards->grant($member->id, ['action' => 'grant', 'decoration_id' => $id, 'sort_order' => 0, 'reason' => '驗收發放'], null);
        $this->assertSame('初心之星', $cards->cards([$member->id])[$member->id]['decorations'][0]['art']['name']);
        $this->assertCount(14, DecorationCatalog::all());
        $this->get('/forum/member-card-builtin/star')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson('/admin/forum/member-cards/decorations', array_replace($data, ['builtin_asset' => 'myth']))->assertUnprocessable();
        $this->postJson('/admin/forum/member-cards/decorations', array_replace($data, ['builtin_asset' => '../../.env']))->assertUnprocessable();
        $lifecycle->apply(MemberCardsPlugin::ID, 'disable', []);
        $this->assertSame([], $cards->cards([$member->id]));
        $this->get('/forum/member-card-builtin/star')->assertNotFound();
        $this->get('/forum/member-card-assets/'.$id)->assertNotFound();
        $this->assertDatabaseHas('forum_decorations', ['id' => $id, 'builtin_asset' => 'star']);
        $this->assertDatabaseCount('forum_member_decorations', 1);
        $lifecycle->apply(MemberCardsPlugin::ID, 'enable', []);
        $this->assertCount(1, $cards->cards([$member->id])[$member->id]['decorations']);
    }

    public function test_admin_permission_is_required_for_legacy_and_plugin_management_routes(): void
    {
        $lifecycle = app(PluginLifecycle::class);
        foreach ([MemberCardsPlugin::ID, SecondaryBannerPlugin::ID] as $id) {
            $lifecycle->apply($id, 'install', []);
            $lifecycle->apply($id, 'enable', []);
        }
        $this->actingAs(Admin::create(['name' => '一般管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'admin', 'status' => 'active']), 'admin');
        $this->get('/admin/forum/member-cards')->assertForbidden();
        $this->get('/admin/forum/appearance')->assertOk()->assertDontSee('secondary-banner-upload', false);
        DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => MemberCardsPlugin::ID, 'admin_role' => 'admin', 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/admin/forum/member-cards')->assertOk();
        $this->get('/admin/forum/member-cards')->assertDontSee('建立稱號／勳章');
        DB::table('forum_plugin_role_permissions')->where('plugin_id', MemberCardsPlugin::ID)->delete();
        $this->get('/admin/forum/member-cards')->assertForbidden();
    }

    public function test_disabled_plugin_does_not_award_experience_and_reenable_does_not_replay_posts(): void
    {
        $lifecycle = app(PluginLifecycle::class);
        $lifecycle->apply(MemberCardsPlugin::ID, 'install', []);
        $member = User::create(['name' => '計分會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        DB::table('forum_boards')->where('slug', 'general')->update(['requires_review' => false]);
        $this->actingAs($member, 'web')->post('/member/forum/general/threads', ['title' => '插件停用期間的文章', 'content' => '不應累積經驗值'])->assertRedirect();
        $this->assertDatabaseCount('forum_exp_events', 0);
        $this->assertDatabaseCount('forum_member_stats', 0);
        $lifecycle->apply(MemberCardsPlugin::ID, 'enable', []);
        $this->assertDatabaseCount('forum_exp_events', 0);
        $this->post('/member/forum/general/threads', ['title' => '插件啟用後的文章', 'content' => '現在才開始累積經驗值'])->assertRedirect();
        $this->assertDatabaseCount('forum_exp_events', 1);
        $this->assertDatabaseHas('forum_member_stats', ['user_id' => $member->id, 'exp' => 10]);
    }
}
