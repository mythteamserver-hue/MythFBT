<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\ForumAppearance;
use B2BMarket\ForumCore\Plugins\PluginLifecycle;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumSecondaryBannerTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_BANNER_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_banner_test_20261128', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(ForumFoundationSeeder::class);
        foreach (['b2bmarket/member-cards', 'b2bmarket/secondary-banner'] as $id) {
            DB::table('forum_plugins')->insert(['id' => $id, 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => $id, 'admin_role' => 'admin', 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_appearance_editor_has_forum_page_secondary_banner_controls(): void
    {
        $this->actingAs($this->admin(), 'admin')->get('/admin/forum/appearance')->assertOk()->assertSee('論壇二級橫幅')->assertSee('secondary_banner_mobile_height', false);
    }

    public function test_only_administrators_can_upload_safe_banner_images(): void
    {
        $url = '/admin/forum/appearance/banner-image';
        $this->postJson($url, ['image' => $this->png()])->assertUnauthorized();
        $this->actingAs(User::create(['name' => '橫幅測試會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']), 'web')
            ->postJson($url, ['image' => $this->png()])->assertUnauthorized();
        $this->actingAs($this->admin('moderator'), 'admin')->postJson($url, ['image' => $this->png()])->assertForbidden();
        $this->actingAs($this->admin(), 'admin')->postJson($url, ['image' => UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"></svg>')])->assertUnprocessable();
        $this->postJson($url, ['image' => $this->png()])->assertCreated()->assertJsonStructure(['id', 'url']);
        $this->assertDatabaseCount('forum_banner_images', 1);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'appearance.banner.upload']);
    }

    public function test_banner_draft_preview_is_private_until_published(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');
        $id = $this->upload();
        $settings = $this->settings($id);
        $this->post('/admin/forum/appearance/preview', $settings)->assertOk()->assertSee('data-forum-secondary-banner', false)->assertSee('社群活動橫幅')->assertSee('data:image/png;base64,', false);
        $this->post('/admin/forum/appearance', $settings + ['action' => 'draft', 'revision' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/forum')->assertOk()->assertDontSee('data-forum-secondary-banner', false);
        Auth::guard('admin')->logout();
        $this->get('/forum/appearance/banner/'.$id)->assertNotFound();
        $this->actingAs($admin, 'admin')->post('/admin/forum/appearance', $settings + ['action' => 'publish', 'revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
        Auth::guard('admin')->logout();
        $this->get('/forum')->assertOk()->assertSee('data-forum-secondary-banner', false)->assertSee('https://example.test/community');
        $this->get('/forum/appearance/banner/'.$id)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_scope_and_disable_apply_without_showing_banner_in_admin_backend(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $id = $this->upload();
        $settings = $this->settings($id);
        $this->post('/admin/forum/appearance', $settings + ['action' => 'publish', 'revision' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/forum/general')->assertOk()->assertSee('data-forum-secondary-banner', false);
        $this->get('/announcements')->assertOk()->assertDontSee('data-forum-secondary-banner', false);
        $this->get('/admin/forum/appearance')->assertOk()->assertDontSee('<section class="forum-secondary-banner', false);
        $this->post('/admin/forum/appearance', array_replace($settings, ['secondary_banner_scope' => 'index', 'action' => 'publish', 'revision' => 1]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/forum/general')->assertOk()->assertDontSee('data-forum-secondary-banner', false);
        $this->get('/forum')->assertOk()->assertSee('data-forum-secondary-banner', false);
        $this->post('/admin/forum/appearance', array_replace($settings, ['secondary_banner_enabled' => 0, 'action' => 'publish', 'revision' => 2]))->assertRedirect()->assertSessionHasNoErrors();
        Auth::guard('admin')->logout();
        $this->get('/forum')->assertOk()->assertDontSee('data-forum-secondary-banner', false);
        $this->get('/forum/appearance/banner/'.$id)->assertNotFound();
    }

    public function test_unsafe_links_invalid_assets_and_dimensions_are_rejected(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $id = $this->upload();
        foreach ([['secondary_banner_link' => 'javascript:alert(1)'], ['secondary_banner_image' => Str::uuid()->toString()], ['secondary_banner_height' => 9999], ['secondary_banner_scope' => 'unknown'], ['secondary_banner_fit' => 'url(evil)']] as $invalid) {
            $this->postJson('/admin/forum/appearance', array_replace($this->settings($id), $invalid, ['action' => 'publish', 'revision' => 0]))->assertUnprocessable();
        }
        $this->assertDatabaseCount('forum_settings', 0);
    }

    public function test_legacy_style_forms_and_cached_styles_do_not_drop_or_break_banner_settings(): void
    {
        $legacy = ['site_name' => '保留原站名', 'tagline' => '論壇', 'welcome_text' => '', 'primary_color' => '#175282', 'nav_color' => '#133657', 'page_color' => '#eef2f6', 'content_width' => 1120, 'density' => 'comfortable'];
        Cache::put('forum:appearance:published', $legacy, 60);
        $this->get('/forum')->assertOk();
        $this->actingAs($this->admin(), 'admin');
        $id = $this->upload();
        $this->post('/admin/forum/appearance', $this->settings($id) + ['action' => 'publish', 'revision' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/admin/forum/appearance', $legacy + ['action' => 'publish', 'revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/forum')->assertOk()->assertSee('保留原站名')->assertSee('data-forum-secondary-banner', false);
    }

    public function test_replaced_and_tampered_images_are_not_served_publicly(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');
        $first = $this->upload();
        $this->post('/admin/forum/appearance', $this->settings($first) + ['action' => 'publish', 'revision' => 0])->assertRedirect();
        $second = $this->upload();
        $this->post('/admin/forum/appearance', $this->settings($second) + ['action' => 'publish', 'revision' => 1])->assertRedirect();
        Auth::guard('admin')->logout();
        $this->get('/forum/appearance/banner/'.$first)->assertNotFound();
        $row = DB::table('forum_banner_images')->where('id', $second)->first();
        Storage::disk('local')->put($row->path, '<svg onload="alert(1)"></svg>');
        $this->get('/forum/appearance/banner/'.$second)->assertNotFound();
    }

    public function test_all_front_pages_scope_never_adds_the_banner_to_admin_layout(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $id = $this->upload();
        $this->post('/admin/forum/appearance', array_replace($this->settings($id), ['secondary_banner_scope' => 'all', 'action' => 'publish', 'revision' => 0]))->assertRedirect()->assertSessionHasNoErrors();
        $this->get('/announcements')->assertOk()->assertSee('data-forum-secondary-banner', false);
        $this->get('/admin/forum/appearance')->assertOk()->assertDontSee('<section class="forum-secondary-banner', false);
        $this->get('/admin/forum/member-cards')->assertOk()->assertDontSee('<section class="forum-secondary-banner', false);
    }

    private function settings(string $id): array
    {
        return array_replace(ForumAppearance::DEFAULTS, ['secondary_banner_enabled' => 1, 'secondary_banner_image' => $id, 'secondary_banner_alt' => '社群活動橫幅',
            'secondary_banner_link' => 'https://example.test/community', 'secondary_banner_scope' => 'forum', 'secondary_banner_height' => 150, 'secondary_banner_mobile_height' => 80, 'secondary_banner_fit' => 'contain']);
    }

    public function test_plugin_disable_blocks_assets_and_uploads_but_keeps_published_banner(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $id = $this->upload();
        $this->post('/admin/forum/appearance', $this->settings($id) + ['action' => 'publish', 'revision' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $before = DB::table('forum_settings')->where('key', 'appearance')->value('value');
        $lifecycle = app(PluginLifecycle::class);
        $lifecycle->apply('b2bmarket/secondary-banner', 'disable', []);
        $this->get('/forum')->assertOk()->assertDontSee('data-forum-secondary-banner', false);
        $this->get('/forum/appearance/banner/'.$id)->assertNotFound();
        $this->postJson('/admin/forum/appearance/banner-image', ['image' => $this->png()])->assertNotFound();
        $this->assertSame($before, DB::table('forum_settings')->where('key', 'appearance')->value('value'));
        $this->assertDatabaseCount('forum_banner_images', 1);
        $lifecycle->apply('b2bmarket/secondary-banner', 'enable', []);
        $this->get('/forum')->assertOk()->assertSee('data-forum-secondary-banner', false);
        $this->get('/forum/appearance/banner/'.$id)->assertOk();
    }

    private function upload(): string
    {
        return $this->postJson('/admin/forum/appearance/banner-image', ['image' => $this->png()])->assertCreated()->json('id');
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('banner.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII='));
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => '橫幅測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }
}
