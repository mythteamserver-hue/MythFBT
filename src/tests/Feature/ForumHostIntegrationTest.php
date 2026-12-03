<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumHostIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_member_login_can_publish_in_forum_and_still_access_marketplace(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        config(['forum.rate_limit_store' => 'array']);
        $password = Str::random(32);
        $member = User::query()->create([
            'name' => '整合測試會員', 'email' => 'forum-host@example.test', 'password' => $password, 'status' => 'active',
        ]);

        $this->get('/forum')->assertOk()->assertSee('一般交流');
        $this->post('/member/login', ['email' => $member->email, 'password' => $password])
            ->assertRedirect(route('member.dashboard'));
        Auth::forgetGuards();
        $this->get('/member/dashboard')->assertOk()->assertSee(route('forum.index'));
        $this->get('/member/listings')->assertOk();
        $this->post('/member/forum/general/threads', ['title' => '整合驗收', 'content' => '論壇沿用商城會員登入'])
            ->assertRedirect();
        $this->assertDatabaseHas('forum_threads', ['user_id' => $member->id, 'admin_id' => null, 'title' => '整合驗收']);
        $this->get('/admin/forum')->assertRedirect(route('admin.login'));
    }

    public function test_existing_admin_login_can_open_moderation_with_separate_guard(): void
    {
        $password = Str::random(32);
        $admin = Admin::query()->create([
            'name' => '整合測試管理員', 'email' => 'forum-admin@example.test', 'password' => $password,
            'status' => 'active', 'role' => 'super_admin',
        ]);

        $this->get('/admin/forum')->assertRedirect(route('admin.login'));
        $this->post('/admin/login', ['email' => $admin->email, 'password' => $password])
            ->assertRedirect(route('forum.admin.index'));
        Auth::forgetGuards();
        $this->get('/admin/forum')->assertOk()->assertSee('論壇審核');
        $this->get('/admin/dashboard')->assertOk()->assertSee(route('forum.admin.plugins.index'));
        $this->get('/admin/plugins')->assertOk();
        $this->get('/member/dashboard')->assertRedirect(route('member.login'));
    }

    public function test_foundation_seed_preserves_existing_board_settings_when_repeated(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        DB::table('forum_boards')->where('slug', 'general')->update([
            'name' => '站方自訂名稱', 'age_requirement' => 'verified',
        ]);
        $this->seed(ForumFoundationSeeder::class);

        $this->assertDatabaseCount('forum_categories', 4);
        $this->assertDatabaseCount('forum_boards', 10);
        $this->assertDatabaseHas('forum_boards', ['slug' => 'general', 'name' => '站方自訂名稱', 'age_requirement' => 'verified']);
        $this->assertDatabaseHas('forum_boards', ['slug' => 'official', 'is_read_only' => true]);
        $this->get('/forum/general')->assertNotFound();
    }
}
