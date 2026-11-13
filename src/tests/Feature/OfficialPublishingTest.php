<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Listing;
use App\Models\User;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OfficialPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['cache.default' => env('PORTAL_TEST_CACHE_STORE', 'array')]);
    }

    public function test_official_content_is_shared_across_public_entries_and_visibility_changes_clear_cache(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        $this->get('/')->assertOk()->assertDontSee('I2 驗收公告');
        $announcement = ['type' => 'ANNOUNCEMENT', 'title' => 'I2 驗收公告', 'content' => '**公開正文**', 'maintenance' => '1'];
        $this->postJson('/admin/forum/publish', $announcement)->assertUnauthorized();
        $this->actingAs($this->admin('moderator'), 'admin')->postJson('/admin/forum/publish', $announcement)->assertForbidden();
        $admin = $this->admin('admin');
        $this->actingAs($admin, 'admin')->get('/admin/forum/publish')->assertOk();
        $this->post('/admin/forum/publish', $announcement)->assertRedirect();
        $this->post('/admin/forum/publish', [
            'type' => 'UPDATE', 'title' => 'I2 驗收更新', 'content' => '修正項目', 'version' => 'v1.2.3', 'release_type' => 'FIX',
        ])->assertRedirect();

        $thread = DB::table('forum_threads')->where('thread_type', 'ANNOUNCEMENT')->sole();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'admin_id' => $admin->id, 'user_id' => null]);
        $this->assertDatabaseHas('forum_posts', ['id' => $thread->last_post_id, 'admin_id' => $admin->id, 'user_id' => null]);

        $url = route('forum.thread', ['official', $thread->id, $thread->slug]);
        $this->get('/announcements')->assertOk()->assertSee($url)->assertDontSee('I2 驗收更新');
        $this->get('/updates')->assertOk()->assertSee('I2 驗收更新')->assertSee('v1.2.3')->assertDontSee('I2 驗收公告');
        $this->get('/forum/official')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('<strong>公開正文</strong>', false)
            ->assertSee('<link rel="canonical" href="'.$url.'">', false)
            ->assertSee('"@type":"Article"', false)->assertSee('"@type":"BreadcrumbList"', false);
        $this->get('/')->assertOk()->assertSee('維護公告')->assertSee($url)->assertSee('I2 驗收更新');

        $this->patch("/admin/forum/threads/{$thread->id}", ['action' => 'hide', 'reason' => '驗證撤回'])->assertRedirect();
        $this->get('/announcements')->assertOk()->assertDontSee('I2 驗收公告');
        $this->get('/')->assertOk()->assertDontSee('I2 驗收公告')->assertDontSee('維護公告');
        $this->get($url)->assertNotFound();

        $this->patch("/admin/forum/threads/{$thread->id}", ['action' => 'restore', 'reason' => '驗證恢復'])->assertRedirect();
        $this->get('/')->assertOk()->assertSee('I2 驗收公告');
        $this->patch("/admin/forum/boards/{$thread->forum_board_id}", ['age_requirement' => 'verified', 'reason' => '驗證限制'])->assertRedirect();
        $this->get('/')->assertOk()->assertDontSee('I2 驗收公告');
        $this->get('/announcements')->assertOk()->assertDontSee('I2 驗收公告');
        $this->get($url)->assertNotFound();
    }

    public function test_portal_cache_refreshes_on_listing_publication_and_withdrawal(): void
    {
        $member = User::query()->create([
            'name' => '測試賣家', 'email' => 'portal-seller@example.test', 'password' => Str::random(32), 'status' => 'active',
        ]);
        $listing = $member->listings()->create([
            'title' => 'I2 驗收商品', 'slug' => 'test-product', 'listing_type' => Listing::TYPE_SECOND_HAND, 'price' => 100,
        ]);

        $this->get('/')->assertOk()->assertDontSee('I2 驗收商品');
        $listing->update(['status' => Listing::STATUS_PUBLISHED, 'published_at' => now(), 'views_count' => 10]);
        $this->get('/')->assertOk()->assertSee('I2 驗收商品');
        $listing->update(['status' => Listing::STATUS_HIDDEN]);
        $this->get('/')->assertOk()->assertDontSee('I2 驗收商品');
    }

    private function admin(string $role): Admin
    {
        return Admin::query()->create([
            'name' => '測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32),
            'status' => 'active', 'role' => $role,
        ]);
    }
}
