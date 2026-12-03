<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\ForumAppearance;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_active_administrators_can_preview_save_and_publish_styles(): void
    {
        $settings = ForumAppearance::DEFAULTS + ['revision' => 0, 'action' => 'publish'];
        $this->getJson('/admin/forum/appearance')->assertUnauthorized();
        $this->postJson('/admin/forum/appearance/preview', $settings)->assertUnauthorized();
        $this->postJson('/admin/forum/appearance', $settings)->assertUnauthorized();
        $member = User::query()->create(['name' => '風格測試會員', 'email' => 'style@example.test', 'password' => Str::random(32), 'status' => 'active']);
        $this->actingAs($member)->postJson('/admin/forum/appearance', $settings)->assertUnauthorized();
        $this->actingAs($this->admin('moderator'), 'admin')->getJson('/admin/forum/appearance')->assertForbidden();
        $this->postJson('/admin/forum/appearance/preview', $settings)->assertForbidden();
        $this->postJson('/admin/forum/appearance', $settings)->assertForbidden();
        $this->actingAs($this->admin('admin', 'suspended'), 'admin')->postJson('/admin/forum/appearance', $settings)->assertRedirect(route('admin.login'));
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/forum/appearance')->assertOk()->assertSee('前台風格編輯')->assertSee('sandbox', false);
        $this->assertDatabaseCount('forum_settings', 0);
    }

    public function test_preview_and_draft_are_private_until_publish_and_publishing_invalidates_cached_style(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        $this->get('/forum')->assertOk();
        $settings = array_replace(ForumAppearance::DEFAULTS, ['site_name' => '自訂論壇名稱', 'welcome_text' => '歡迎來到我們的社群', 'primary_color' => '#724020']);
        $admin = $this->admin('admin');
        $this->actingAs($admin, 'admin')->post('/admin/forum/appearance/preview', $settings)
            ->assertOk()->assertSee('自訂論壇名稱')->assertSee('商城綜合討論')->assertSee('--blue:#724020', false);
        $this->assertDatabaseCount('forum_settings', 0);
        $this->post('/admin/forum/appearance', $settings + ['revision' => 0, 'action' => 'draft'])->assertRedirect(route('forum.admin.appearance'));
        $this->get('/forum')->assertOk()->assertDontSee('自訂論壇名稱');
        $this->get('/admin/forum/appearance')->assertOk()->assertSee('自訂論壇名稱');
        $this->post('/admin/forum/appearance', $settings + ['revision' => 1, 'action' => 'publish'])->assertRedirect();
        $this->get('/forum')->assertOk()->assertSee('自訂論壇名稱')->assertSee('歡迎來到我們的社群')->assertSee('--blue:#724020', false);
        $this->assertDatabaseHas('forum_settings', ['key' => 'appearance', 'revision' => 2, 'updated_by' => $admin->id]);
        $log = DB::table('forum_moderation_logs')->where('action', 'appearance.publish')->sole();
        $this->assertSame($admin->id, $log->admin_id);
        $this->assertContains('site_name', json_decode($log->metadata, true)['changed']);
        $this->assertDatabaseCount('forum_moderation_logs', 2);
    }

    public function test_invalid_markup_colors_and_stale_revision_cannot_change_published_style(): void
    {
        $this->actingAs($this->admin('super_admin'), 'admin');
        $valid = ForumAppearance::DEFAULTS + ['revision' => 0, 'action' => 'publish'];
        foreach ([['site_name' => '<img src=x onerror=alert(1)>'], ['primary_color' => '#fff; color:red'], ['primary_color' => '#ffffff'], ['page_color' => '#000000'], ['content_width' => 9999], ['density' => 'unknown']] as $invalid) {
            $this->postJson('/admin/forum/appearance', array_replace($valid, $invalid))->assertUnprocessable();
        }
        $this->assertDatabaseCount('forum_settings', 0);
        $this->post('/admin/forum/appearance', $valid)->assertRedirect();
        $this->postJson('/admin/forum/appearance', array_replace($valid, ['site_name' => '過時更新']))->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->post('/admin/forum/appearance', $valid)->assertSessionHasErrors('revision');
        $this->get('/admin/forum/appearance')->assertOk()->assertSee('name="revision" value="0"', false);
        $this->get('/forum')->assertOk()->assertDontSee('過時更新');
        $this->assertDatabaseCount('forum_moderation_logs', 1);
    }

    public function test_preview_excludes_member_only_and_age_restricted_boards(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        DB::table('forum_boards')->where('slug', 'general')->update(['name' => '年齡限制測試版', 'age_requirement' => 'verified']);
        DB::table('forum_boards')->where('slug', 'suggestions')->update(['name' => '會員私密測試版', 'minimum_role' => 'member']);
        $this->assertDatabaseHas('forum_boards', ['name' => '會員私密測試版', 'minimum_role' => 'member']);
        $this->actingAs($this->admin('super_admin'), 'admin')->post('/admin/forum/appearance/preview', ForumAppearance::DEFAULTS)
            ->assertOk()->assertDontSee('年齡限制測試版')->assertDontSee('會員私密測試版');
    }

    private function admin(string $role, string $status = 'active'): Admin
    {
        return Admin::query()->create(['name' => '風格管理測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => $status]);
    }
}
