<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Forum\ForumHealth;
use App\Services\Forum\ForumVersion;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumDashboardProfileTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_D31_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_d31_test_20261126', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array', 'forum-dashboard.snapshot_store' => 'array', 'cache.stores.redis' => ['driver' => 'array']]);
        $this->seed(ForumFoundationSeeder::class);
        Http::preventStrayRequests();
    }

    public function test_dashboard_requires_active_admin_and_scopes_moderator_counts_and_system_panels(): void
    {
        $this->getJson('/admin/dashboard')->assertUnauthorized();
        $member = $this->member();
        $this->actingAs($member, 'web')->getJson('/admin/dashboard')->assertUnauthorized();
        $this->post('/member/forum/general/threads', ['title' => '範圍內', 'content' => '正文']);
        $this->post('/member/forum/marketplace/threads', ['title' => '範圍外', 'content' => '正文']);
        $moderator = $this->admin('moderator');
        DB::table('forum_moderator_scopes')->insert(['admin_id' => $moderator->id, 'all_boards' => false]);
        $board = DB::table('forum_boards')->where('slug', 'general')->value('id');
        DB::table('forum_board_moderators')->insert(['admin_id' => $moderator->id, 'forum_board_id' => $board]);
        $this->actingAs($moderator, 'admin')->get('/admin/dashboard')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['threads'] === 1 && $stats['posts'] === 1 && $stats['pending'] === 0)
            ->assertDontSee('系統健康值')->assertDontSee('最新正式版')->assertDontSee('插件狀態');
        DB::table('forum_board_moderators')->where('admin_id', $moderator->id)->delete();
        $this->get('/admin/dashboard')->assertOk()->assertViewHas('stats', fn ($stats) => $stats['threads'] === 0);
        $this->actingAs($this->admin(), 'admin')->get('/admin/dashboard')->assertOk()->assertSee('系統健康值')->assertSee('未啟用')->assertSee('開發版本（尚未封裝）')
            ->assertViewHas('stats', fn ($stats) => $stats['threads'] === 2 && $stats['pending'] === 0);
        $inactive = $this->admin();
        $inactive->update(['status' => 'disabled']);
        $this->actingAs($inactive, 'admin')->getJson('/admin/dashboard')->assertRedirect(route('admin.login'));
        Http::assertNothingSent();
    }

    public function test_plugin_missing_code_is_abnormal_and_health_unknown_is_not_faked_as_verified(): void
    {
        DB::table('forum_plugins')->insert(['id' => 'example/missing', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        Storage::fake('local');
        $this->actingAs($this->admin(), 'admin')->get('/admin/dashboard')->assertOk()
            ->assertViewHas('system', fn ($system) => $system['plugins']['installed'] === 1 && $system['plugins']['abnormal'] === 1
                && $system['health']['checks']['scheduler']['state'] === 'unknown' && $system['health']['verified'] === 3);
        $snapshot = app(ForumHealth::class)->snapshot();
        $this->assertSame('na', $snapshot['checks']['queue']['state']);
        $this->assertSame('partial', $snapshot['state']);
        $this->assertSame(100, $snapshot['score']);
        Cache::forget('forum:health:v1');
        config(['cache.stores.redis' => ['driver' => 'unavailable']]);
        app('cache')->forgetDriver('redis');
        $snapshot = app(ForumHealth::class)->snapshot();
        $this->assertSame('fail', $snapshot['checks']['redis']['state']);
        $this->assertSame(67, $snapshot['score']);
        $this->assertSame('degraded', $snapshot['state']);
    }

    public function test_member_can_only_update_own_profile_and_public_page_is_opt_in_and_excludes_private_data(): void
    {
        $member = $this->member();
        $other = $this->member();
        $this->get('/members/'.$member->uuid)->assertNotFound();
        $this->getJson('/member/profile')->assertUnauthorized();
        $this->actingAs($member, 'web')->get('/member/profile')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $data = ['name' => '我的名稱', 'email' => $member->email, 'display_name' => '公開暱稱', 'bio' => '<script>unsafe()</script>', 'is_public' => 1,
            'user_id' => $other->id, 'status' => 'super_admin', 'email_verified_at' => now()->toIso8601String()];
        $this->patch('/member/profile', $data)->assertRedirect(route('member.profile'));
        $this->assertSame('active', $member->fresh()->status);
        $this->assertNull($member->fresh()->email_verified_at);
        $this->assertNull($other->profile);
        $this->post('/member/forum/general/threads', ['title' => '可公開主題', 'content' => '正文']);
        DB::table('forum_boards')->where('slug', 'marketplace')->update(['minimum_role' => 'member']);
        $this->post('/member/forum/marketplace/threads', ['title' => '會員區主題不可列出', 'content' => '正文']);
        Auth::guard('web')->logout();
        $this->get('/members/'.$member->uuid)->assertOk()->assertSee('公開暱稱')->assertSee('&lt;script&gt;unsafe()&lt;/script&gt;', false)
            ->assertDontSee('<script>unsafe()', false)->assertDontSee($member->email)->assertDontSee('會員區主題不可列出')->assertSee('可公開主題');
        $this->actingAs($member, 'web')->patch('/member/profile', array_replace($data, ['is_public' => 0]))->assertRedirect();
        $this->get('/members/'.$member->uuid)->assertNotFound();
    }

    public function test_sensitive_changes_require_current_password_and_member_password_update_logs_out(): void
    {
        $member = $this->member();
        $this->actingAs($member, 'web');
        $data = ['name' => $member->name, 'email' => 'changed@example.test', 'is_public' => 0];
        $this->patchJson('/member/profile', $data)->assertUnprocessable();
        $this->patchJson('/member/profile', $data + ['current_password' => 'wrong'])->assertUnprocessable();
        $this->patch('/member/profile', $data + ['current_password' => 'Password12345!', 'password' => 'NewPassword12345!', 'password_confirmation' => 'NewPassword12345!'])->assertRedirect(route('member.login'));
        $this->assertGuest('web');
        $this->assertSame('changed@example.test', $member->fresh()->email);
        $this->assertTrue(password_verify('NewPassword12345!', $member->fresh()->password));
    }

    public function test_admin_profile_cannot_elevate_role_and_cannot_be_changed_via_member_guard(): void
    {
        $admin = $this->admin('moderator');
        $this->actingAs($this->member(), 'web')->patchJson('/admin/profile', ['name' => '越權'])->assertUnauthorized();
        $this->actingAs($admin, 'admin')->get('/admin/profile')->assertOk();
        $this->patch('/admin/profile', ['name' => '新名稱', 'email' => $admin->email, 'role' => 'super_admin', 'status' => 'disabled'])->assertRedirect(route('admin.profile'));
        $this->assertSame('moderator', $admin->fresh()->role);
        $this->assertSame('active', $admin->fresh()->status);
        $this->assertDatabaseHas('forum_moderation_logs', ['admin_id' => $admin->id, 'action' => 'account.profile']);
        $this->patchJson('/admin/profile', ['name' => '新名稱', 'email' => 'new-admin@example.test'])->assertUnprocessable();
    }

    public function test_avatar_is_private_safe_and_hidden_again_when_profile_is_disabled(): void
    {
        Storage::fake('local');
        $member = $this->member();
        $this->actingAs($member, 'web');
        $data = ['name' => $member->name, 'email' => $member->email, 'is_public' => 0];
        $this->patchJson('/member/profile', $data + ['avatar' => UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"/>')])->assertUnprocessable();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jL1sAAAAASUVORK5CYII=');
        $this->patch('/member/profile', $data + ['avatar' => UploadedFile::fake()->createWithContent('avatar.png', $png)])->assertRedirect();
        $this->get('/members/'.$member->uuid.'/avatar')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        Auth::guard('web')->logout();
        $this->get('/members/'.$member->uuid.'/avatar')->assertNotFound();
        $this->actingAs($member, 'web')->patch('/member/profile', array_replace($data, ['is_public' => 1]))->assertRedirect();
        Auth::guard('web')->logout();
        $this->get('/members/'.$member->uuid.'/avatar')->assertOk();
        $member->update(['status' => 'banned']);
        $this->get('/members/'.$member->uuid.'/avatar')->assertNotFound();
    }

    public function test_version_settings_and_network_are_scoped_cached_and_retain_last_success(): void
    {
        $this->actingAs($this->admin('moderator'), 'admin')->postJson('/admin/dashboard/version', ['action' => 'check'])->assertForbidden();
        $this->actingAs($this->admin('admin'), 'admin')->postJson('/admin/dashboard/version', ['action' => 'configure', 'owner' => 'test', 'repository' => 'forum'])->assertForbidden();
        $this->actingAs($this->admin(), 'admin')->postJson('/admin/dashboard/version', ['action' => 'configure', 'owner' => 'http://127.0.0.1', 'repository' => '../secret'])->assertUnprocessable();
        $this->post('/admin/dashboard/version', ['action' => 'configure', 'owner' => 'example', 'repository' => 'forum'])->assertRedirect();
        $version = app(ForumVersion::class);
        Http::fake(['api.github.com/repos/example/forum/releases/latest' => Http::sequence()->push(['tag_name' => 'v0.9.99', 'draft' => false, 'prerelease' => false])->push(['message' => 'unavailable'], 503)]);
        $this->post('/admin/dashboard/version', ['action' => 'check'])->assertRedirect();
        $this->assertSame('0.9.99', $version->state()['latest']);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://api.github.com/repos/example/forum/releases/latest' && $request->method() === 'GET');
        $version->refresh();
        Http::assertSentCount(1);
        $state = $version->refresh(true);
        $this->assertSame('error', $state['status']);
        $this->assertSame('0.9.99', $state['latest']);
        $this->assertNotNull($state['success_at']);
        $this->assertSame('https://github.com/example/forum/releases/tag/v0.9.99', $state['url']);
    }

    private function member(): User
    {
        return User::create(['name' => '個人頁測試', 'email' => Str::uuid().'@example.test', 'password' => 'Password12345!', 'status' => 'active']);
    }

    public function test_release_check_accepts_existing_standalone_tag_convention_and_rejects_prereleases(): void
    {
        $this->actingAs($this->admin(), 'admin')->post('/admin/dashboard/version', ['action' => 'configure', 'owner' => 'example', 'repository' => 'standalone'])->assertRedirect();
        Http::fake(['*' => Http::sequence()->push(['tag_name' => 'forum-standalone-v0.9.6', 'draft' => false, 'prerelease' => false])
            ->push(['tag_name' => 'v1.0.0', 'draft' => false, 'prerelease' => true])]);
        $version = app(ForumVersion::class);
        $this->assertSame('0.9.6', $version->refresh(true)['latest']);
        $state = $version->refresh(true);
        $this->assertSame('error', $state['status']);
        $this->assertSame('0.9.6', $state['latest']);
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => 'Dashboard 測試', 'email' => Str::uuid().'@example.test', 'password' => 'Password12345!', 'role' => $role, 'status' => 'active']);
    }
}
