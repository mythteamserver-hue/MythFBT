<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PermissionPlugin;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\PluginRoutes;
use B2BMarket\ForumCore\Plugins\SurfacePlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumPluginSdkTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_P1_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_p1_test_20261126', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array', 'forum.plugins' => [SdkExamplePlugin::class]]);
        if (class_exists(PluginRoutes::class)) {
            app(PluginRoutes::class)->register();
        }
        DB::table('forum_plugins')->insert(['id' => 'test/sdk', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_declared_public_route_is_available_only_while_plugin_and_version_are_active(): void
    {
        $this->getJson('/extensions/test/sdk/catalog')->assertOk()->assertJsonPath('surface', 'public');
        DB::table('forum_plugins')->where('id', 'test/sdk')->update(['enabled' => false]);
        $this->getJson('/extensions/test/sdk/catalog')->assertNotFound();
        DB::table('forum_plugins')->where('id', 'test/sdk')->update(['enabled' => true, 'version' => '0.9.0']);
        $this->getJson('/extensions/test/sdk/catalog')->assertNotFound();
    }

    public function test_disabled_member_and_admin_routes_do_not_run_get_or_post_handlers(): void
    {
        DB::table('forum_plugins')->where('id', 'test/sdk')->update(['enabled' => false]);
        foreach (['member', 'admin'] as $audience) {
            $this->getJson('/'.$audience.'/extensions/test/sdk/settings')->assertNotFound();
            $this->postJson('/'.$audience.'/extensions/test/sdk/settings')->assertNotFound();
        }
        $this->assertDatabaseMissing('forum_settings', ['key' => 'sdk-write']);
    }

    public function test_private_routes_use_existing_host_guards_before_controller_execution(): void
    {
        $this->getJson('/member/extensions/test/sdk/settings')->assertUnauthorized();
        $this->postJson('/admin/extensions/test/sdk/settings')->assertUnauthorized();
        $member = User::create(['name' => 'SDK 會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $this->actingAs($member, 'web')->postJson('/admin/extensions/test/sdk/settings')->assertUnauthorized();
        $this->getJson('/member/extensions/test/sdk/settings')->assertForbidden();
        $admin = Admin::create(['name' => 'SDK 管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->getJson('/admin/extensions/test/sdk/settings')->assertOk()->assertJsonPath('surface', 'admin');
        $this->assertDatabaseMissing('forum_settings', ['key' => 'sdk-write']);
    }

    public function test_only_super_admin_can_grant_scoped_plugin_permissions_and_revocations_are_immediate(): void
    {
        $member = User::create(['name' => 'SDK 權限會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $admin = Admin::create(['name' => 'SDK 超管', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
        $group = DB::table('forum_groups')->where('slug', 'member')->value('id');
        $url = '/admin/plugins/test/sdk/permissions';
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSee('插件權限');
        $data = ['audience' => 'member', 'group_id' => $group, 'revision' => 0, 'permissions' => ['manage' => 1], 'reason' => '授權會員'];
        $this->post($url, $data)->assertRedirect();
        Auth::guard('admin')->logout();
        $this->actingAs($member, 'web')->postJson('/member/extensions/test/sdk/settings')->assertOk();
        $this->postJson($url, $data)->assertUnauthorized();
        $this->actingAs($admin, 'admin')->postJson($url, array_replace($data, ['revision' => 1, 'permissions' => ['moderate' => 1]]))->assertUnprocessable();
        $this->post($url, array_replace($data, ['revision' => 1, 'permissions' => ['manage' => 0]]))->assertRedirect();
        $this->postJson($url, array_replace($data, ['revision' => 1]))->assertConflict();
        $this->actingAs($member, 'web')->getJson('/member/extensions/test/sdk/settings')->assertForbidden();
        $this->assertDatabaseHas('forum_moderation_logs', ['admin_id' => $admin->id, 'action' => 'plugin.permissions']);
    }

    public function test_cached_routes_still_enforce_role_grants_and_plugin_disable(): void
    {
        $admin = Admin::create(['name' => 'SDK 管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'admin', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->getJson('/admin/extensions/test/sdk/settings')->assertForbidden();
        DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => 'test/sdk', 'admin_role' => 'admin', 'permission' => 'moderate', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $router = app('router');
        $router->setCompiledRoutes($router->getRoutes()->compile());
        $this->getJson('/admin/extensions/test/sdk/settings')->assertOk();
        $this->postJson('/admin/extensions/test/sdk/settings')->assertOk();
        DB::table('forum_plugins')->where('id', 'test/sdk')->update(['enabled' => false]);
        $this->getJson('/admin/extensions/test/sdk/settings')->assertNotFound();
        $this->postJson('/admin/extensions/test/sdk/settings')->assertNotFound();
    }

    public function test_frontend_plugin_navigation_is_escaped_and_removed_when_disabled(): void
    {
        $this->get('/forum')->assertOk()->assertSee('SDK 公開入口')->assertDontSee('<b>SDK 公開入口</b>', false)->assertDontSee('<script>sdkUnsafe()</script>', false);
        DB::table('forum_plugins')->where('id', 'test/sdk')->update(['enabled' => false]);
        $this->get('/forum')->assertOk()->assertDontSee('SDK 公開入口');
    }

    public function test_missing_plugin_code_can_be_disabled_and_uninstalled_without_erasing_business_data(): void
    {
        config(['forum.plugins' => []]);
        DB::table('forum_settings')->insert(['key' => 'sdk-business', 'value' => '{"kept":true}', 'updated_at' => now()]);
        $admin = Admin::create(['name' => 'SDK 清理測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->post('/admin/plugins/test/sdk', ['action' => 'disable'])->assertRedirect();
        $this->get('/admin/plugins')->assertOk()->assertSee('未部署程式')->assertSee('test/sdk');
        $this->post('/admin/plugins/test/sdk', ['action' => 'uninstall'])->assertRedirect();
        $this->assertDatabaseMissing('forum_plugins', ['id' => 'test/sdk']);
        $this->assertDatabaseHas('forum_settings', ['key' => 'sdk-business']);
        $this->assertDatabaseHas('forum_plugin_logs', ['plugin_id' => 'test/sdk', 'action' => 'uninstall']);
    }

    public function test_cached_route_is_rejected_when_its_current_plugin_definition_changes(): void
    {
        $router = app('router');
        $router->setCompiledRoutes($router->getRoutes()->compile());
        config(['sdk.catalog_path' => 'new-catalog']);
        $this->getJson('/extensions/test/sdk/catalog')->assertNotFound();
    }

    public function test_disabled_groups_and_revoked_grants_remove_member_navigation_and_server_access(): void
    {
        $member = User::create(['name' => 'SDK 導覽測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $group = DB::table('forum_groups')->where('slug', 'member')->value('id');
        DB::table('forum_plugin_group_permissions')->insert(['plugin_id' => 'test/sdk', 'forum_group_id' => $group, 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($member, 'web')->get('/forum')->assertSee('SDK 會員入口');
        $this->getJson('/member/extensions/test/sdk/settings')->assertOk();
        DB::table('forum_groups')->where('id', $group)->update(['is_active' => false]);
        $this->get('/forum')->assertDontSee('SDK 會員入口');
        $this->postJson('/member/extensions/test/sdk/settings')->assertForbidden();
        $this->assertDatabaseMissing('forum_settings', ['key' => 'sdk-write']);
    }

    public function test_private_surfaces_require_admin_role_permission_and_public_profile_opt_in(): void
    {
        $admin = Admin::create(['name' => 'SDK 區塊測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'moderator', 'status' => 'active']);
        $this->actingAs($admin, 'admin')->get('/admin/dashboard')->assertDontSee('SDK 管理區塊')->assertDontSee('SDK 管理入口');
        DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => 'test/sdk', 'admin_role' => 'moderator', 'permission' => 'moderate', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->get('/admin/dashboard')->assertSee('SDK 管理區塊')->assertSee('SDK 管理入口')->assertDontSee('<script>sdkUnsafe()</script>', false);
        $member = User::create(['name' => 'SDK 公開資料測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $this->get('/members/'.$member->uuid)->assertNotFound();
        $profile = $member->profile()->firstOrNew();
        $profile->forceFill(['is_public' => true, 'display_name' => '公開暱稱']);
        $member->profile()->save($profile);
        $this->get('/members/'.$member->uuid)->assertOk()->assertSee('SDK 公開資料區塊')->assertDontSee($member->email);
    }

    public function test_missing_configured_plugin_class_does_not_break_admin_recovery(): void
    {
        $admin = Admin::create(['name' => '部署復原測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => 'super_admin', 'status' => 'active']);
        config(['forum.plugins' => ['Vendor\\Removed\\MissingPlugin']]);
        $this->actingAs($admin, 'admin')->get('/admin/plugins')->assertOk()->assertSee('未部署程式');
        $this->post('/admin/plugins/test/sdk', ['action' => 'disable'])->assertRedirect();
    }

    public function test_authentication_and_permission_checks_happen_before_private_model_binding(): void
    {
        $this->getJson('/member/extensions/test/sdk/people/999999')->assertUnauthorized();
        $member = User::create(['name' => '模型所有權測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $other = User::create(['name' => '另一會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $this->actingAs($member, 'web')->getJson('/member/extensions/test/sdk/people/999999')->assertForbidden();
        $group = DB::table('forum_groups')->where('slug', 'member')->value('id');
        DB::table('forum_plugin_group_permissions')->insert(['plugin_id' => 'test/sdk', 'forum_group_id' => $group, 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->getJson('/member/extensions/test/sdk/people/'.$member->id)->assertOk()->assertJsonPath('user_id', $member->id);
        $this->getJson('/member/extensions/test/sdk/people/'.$other->id)->assertNotFound();
    }

    public function test_unsupported_route_security_options_are_rejected_instead_of_silently_ignored(): void
    {
        $plugin = new class extends SdkExamplePlugin
        {
            public function routes(): array
            {
                $routes = parent::routes();
                $routes[0]['middleware'] = ['can:update,user'];

                return $routes;
            }
        };
        $this->expectException(\LogicException::class);
        app(PluginRoutes::class)->definitions($plugin);
    }
}

class SdkExamplePlugin implements PermissionPlugin, SurfacePlugin
{
    public function manifest(): PluginManifest
    {
        return new PluginManifest('test/sdk', '1.0.0', '^0.1', [
            ForumHook::PublicNavigation,
            ForumHook::MemberNavigation,
            ForumHook::AdminNavigation,
            ForumHook::AdminDashboard,
            ForumHook::ForumIndex,
            ForumHook::PublicProfile,
        ]);
    }

    public function surfaces(object $context, array $settings): array
    {
        $audience = match ($context->hook) {
            ForumHook::MemberNavigation => 'member',
            ForumHook::AdminNavigation, ForumHook::AdminDashboard => 'admin',
            default => 'public',
        };
        $label = match ($context->hook) {
            ForumHook::PublicNavigation => 'SDK 公開入口',
            ForumHook::MemberNavigation => 'SDK 會員入口',
            ForumHook::AdminNavigation => 'SDK 管理入口',
            ForumHook::AdminDashboard => 'SDK 管理區塊',
            ForumHook::PublicProfile => 'SDK 公開資料區塊',
            default => 'SDK 首頁區塊',
        };

        return [['label' => '<b>'.$label.'</b>', 'text' => '<script>sdkUnsafe()</script>', 'route' => $audience === 'public' ? 'public.catalog' : $audience.'.settings']];
    }

    public function routes(): array
    {
        return [
            ['name' => 'person', 'path' => 'people/{user}', 'audience' => 'member', 'methods' => ['GET'], 'permission' => 'manage', 'action' => [SdkExampleController::class, 'boundMember']],
            ['name' => 'catalog', 'path' => config('sdk.catalog_path', 'catalog'), 'audience' => 'public', 'methods' => ['GET'], 'action' => [SdkExampleController::class, 'catalog']],
            ['name' => 'settings', 'path' => 'settings', 'audience' => 'member', 'methods' => ['GET', 'POST'], 'permission' => 'manage', 'action' => [SdkExampleController::class, 'member']],
            ['name' => 'settings', 'path' => 'settings', 'audience' => 'admin', 'methods' => ['GET', 'POST'], 'permission' => 'moderate', 'action' => [SdkExampleController::class, 'administrator']],
        ];
    }

    public function permissions(): array
    {
        return ['manage' => ['label' => '管理本人資料', 'audience' => 'member'], 'moderate' => ['label' => '處理申請', 'audience' => 'admin']];
    }
}

class SdkExampleController
{
    public function catalog(): JsonResponse
    {
        return response()->json(['surface' => 'public']);
    }

    public function member(Request $request): JsonResponse
    {
        return $this->respond($request, 'member');
    }

    public function administrator(Request $request): JsonResponse
    {
        return $this->respond($request, 'admin');
    }

    public function boundMember(Request $request, User $user): JsonResponse
    {
        abort_unless($request->user('web')->is($user), 404);

        return response()->json(['user_id' => $user->id]);
    }

    private function respond(Request $request, string $audience): JsonResponse
    {
        if ($request->isMethod('POST')) {
            DB::table('forum_settings')->updateOrInsert(['key' => 'sdk-write'], ['value' => '{}', 'updated_at' => now()]);
        }

        return response()->json(['surface' => $audience]);
    }
}
