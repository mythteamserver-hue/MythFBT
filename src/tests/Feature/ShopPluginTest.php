<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Category;
use App\Models\Listing;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ShopPluginTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_URL = '/extensions/b2bmarket/shop';

    private const MEMBER_URL = '/member/extensions/b2bmarket/shop';

    private const ADMIN_URL = '/admin/extensions/b2bmarket/shop';

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_S1_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_s1_test_20261127', DB::connection()->getDatabaseName());
        }
    }

    public function test_bundled_shop_is_available_for_install_but_not_enabled_automatically(): void
    {
        $this->actingAs($this->administrator(), 'admin')->get('/admin/plugins')->assertOk()->assertSee('b2bmarket/shop');
        $this->assertDatabaseMissing('forum_plugins', ['id' => 'b2bmarket/shop']);
        $this->get(self::PUBLIC_URL)->assertNotFound();
        $this->post('/admin/plugins/b2bmarket/shop', ['action' => 'install'])->assertRedirect();
        $this->assertDatabaseHas('forum_plugins', ['id' => 'b2bmarket/shop', 'enabled' => false]);
    }

    public function test_application_uses_shared_identity_and_defaults_to_pending_without_privilege_escalation(): void
    {
        $this->enable();
        $member = $this->member();
        $this->getJson(self::MEMBER_URL)->assertUnauthorized();
        $this->actingAs($member, 'web')->postJson(self::MEMBER_URL, $this->application())->assertForbidden();
        $this->grant();
        $this->postJson(self::MEMBER_URL, $this->application() + ['status' => 'approved', 'user_id' => 999])->assertUnprocessable();
        $this->post(self::MEMBER_URL, $this->application())->assertRedirect();
        $this->assertDatabaseHas('seller_profiles', ['user_id' => $member->id, 'status' => 'pending', 'revision' => 1]);
        $this->assertSame(1, User::count());
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertNotFound();
    }

    public function test_review_publishes_only_eligible_products_and_public_fields(): void
    {
        $this->enable();
        $member = $this->member();
        $shop = $this->shop($member);
        $this->actingAs($this->administrator(), 'admin')->post(self::ADMIN_URL.'/'.$shop->id, ['action' => 'approve', 'revision' => 0, 'reason' => '資料核對完成'])->assertRedirect();
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'shop.approve', 'target_id' => $shop->id]);
        $published = $this->listing($member, '公開商品', 'published');
        $this->listing($member, '草稿秘密', 'draft');
        $this->listing($member, '未到日期', 'published')->update(['published_at' => now()->addDay()]);
        $this->listing($member, '已刪除商品', 'published')->delete();
        $this->get(self::PUBLIC_URL)->assertOk()->assertSee('範例店鋪')->assertDontSee($member->email)->assertDontSee('private-tax');
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertOk()->assertSee('公開商品')->assertDontSee('草稿秘密')->assertDontSee('未到日期')->assertDontSee('已刪除商品')->assertDontSee('private-company');
        $this->get(self::PUBLIC_URL.'/shops/sample-shop/items/'.$published->id)->assertOk()->assertSee('公開商品')->assertDontSee('<script>alert', false);
        $member->update(['status' => 'banned']);
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertNotFound();
    }

    public function test_member_edits_are_owned_require_review_and_reject_stale_updates(): void
    {
        $this->enable();
        $this->grant();
        $owner = $this->member();
        $shop = $this->shop($owner, 'approved');
        $this->actingAs($this->member(), 'web')->postJson(self::MEMBER_URL, $this->application() + ['shop_id' => $shop->id])->assertUnprocessable();
        $this->assertSame('範例店鋪', $shop->fresh()->shop_name);
        $data = ['shop_name' => '店鋪新名稱', 'content' => '**新說明**', 'revision' => 0];
        $this->actingAs($owner, 'web')->post(self::MEMBER_URL, $data)->assertRedirect();
        $this->assertSame('pending', $shop->fresh()->status);
        $this->assertSame('sample-shop', $shop->fresh()->shop_slug);
        $this->postJson(self::MEMBER_URL, $data)->assertConflict();
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertNotFound();
        $this->get(self::MEMBER_URL)->assertOk()->assertSee('data-forum-editor', false);
        $shop->update(['status' => 'suspended']);
        $this->postJson(self::MEMBER_URL, array_replace($data, ['revision' => 1]))->assertForbidden();
    }

    public function test_admin_grants_and_revisions_protect_review_and_suspension(): void
    {
        $this->enable();
        $shop = $this->shop($this->member());
        $this->actingAs($this->administrator('admin'), 'admin');
        $data = ['action' => 'approve', 'revision' => 0, 'reason' => '核准'];
        $this->postJson(self::ADMIN_URL.'/'.$shop->id, $data)->assertForbidden();
        DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => 'b2bmarket/shop', 'admin_role' => 'admin', 'permission' => 'review', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->post(self::ADMIN_URL.'/'.$shop->id, $data)->assertRedirect();
        $this->postJson(self::ADMIN_URL.'/'.$shop->id, $data)->assertConflict();
        $this->post(self::ADMIN_URL.'/'.$shop->id, ['action' => 'suspend', 'revision' => 1, 'reason' => '違反規則'])->assertRedirect();
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertNotFound();
        $this->get(self::ADMIN_URL.'?status=suspended')->assertOk()->assertSee('待審核店鋪')->assertSee('private-company');
    }

    public function test_duplicate_slugs_and_excessive_application_attempts_are_rejected(): void
    {
        $this->enable();
        $this->grant();
        $this->shop($this->member());
        $this->actingAs($this->member(), 'web')->postJson(self::MEMBER_URL, $this->application())->assertUnprocessable();
        for ($i = 0; $i < 4; $i++) {
            $this->postJson(self::MEMBER_URL, [])->assertUnprocessable();
        }
        $this->postJson(self::MEMBER_URL, $this->application())->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertSame(1, SellerProfile::count());
    }

    public function test_shop_editor_and_public_markdown_are_sanitized(): void
    {
        $this->enable();
        $this->grant();
        $owner = $this->member();
        $this->actingAs($owner, 'web')->postJson(self::MEMBER_URL.'/preview', ['content' => '**店鋪**<script>alert(1)</script>'])->assertOk()->assertJsonPath('limit', 20000)->assertDontSee('<script>', false);
        $shop = $this->shop($owner, 'approved');
        $shop->forceFill(['description' => "**安全介紹**\n\n<script>alert(1)</script>", 'review_reason' => 'internal-secret'])->save();
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertOk()->assertSee('<strong>安全介紹</strong>', false)->assertDontSee('<script>alert', false)->assertDontSee('internal-secret');
    }

    public function test_public_images_require_public_shop_listing_and_safe_mime(): void
    {
        Storage::fake('local');
        $this->enable();
        $owner = $this->member();
        $shop = $this->shop($owner, 'approved');
        $listing = $this->listing($owner, '圖片商品', 'published');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aK1cAAAAASUVORK5CYII=');
        $path = UploadedFile::fake()->createWithContent('cover.png', $png)->store('listings/'.$listing->uuid, 'local');
        $image = $listing->images()->create(['path' => $path, 'is_cover' => true]);
        $url = self::PUBLIC_URL.'/shops/sample-shop/items/'.$listing->id.'/images/'.$image->id;
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $listing->update(['status' => 'hidden']);
        $this->get($url)->assertNotFound();
        $listing->update(['status' => 'published']);
        Storage::disk('local')->put($path, '<svg onload="alert(1)"></svg>');
        $this->get($url)->assertNotFound();
        $shop->update(['status' => 'suspended']);
        $this->get($url)->assertNotFound();
    }

    public function test_plugin_disable_and_uninstall_preserve_shop_data_and_remove_all_surfaces(): void
    {
        $this->enable();
        $shop = $this->shop($this->member(), 'approved');
        $this->get('/forum')->assertOk()->assertSee('店鋪目錄');
        $this->actingAs($this->administrator(), 'admin')->post('/admin/plugins/b2bmarket/shop', ['action' => 'disable'])->assertRedirect();
        $this->get(self::PUBLIC_URL)->assertNotFound();
        $this->postJson(self::ADMIN_URL.'/'.$shop->id, ['action' => 'approve'])->assertNotFound();
        $this->get('/forum')->assertOk()->assertDontSee('店鋪目錄');
        $this->post('/admin/plugins/b2bmarket/shop', ['action' => 'uninstall'])->assertRedirect();
        $this->assertDatabaseHas('seller_profiles', ['id' => $shop->id]);
    }

    public function test_other_sellers_items_and_inactive_categories_are_not_publicly_exposed(): void
    {
        $this->enable();
        $owner = $this->member();
        $this->shop($owner, 'approved');
        $foreign = $this->listing($this->member(), '其他賣家的商品', 'published');
        $this->get(self::PUBLIC_URL.'/shops/sample-shop/items/'.$foreign->id)->assertNotFound();
        $category = Category::create(['name' => '私人分類', 'slug' => 'private-category', 'is_active' => false]);
        $hidden = $this->listing($owner, '分類已關閉的商品', 'published');
        $hidden->update(['category_id' => $category->id]);
        $this->get(self::PUBLIC_URL.'/shops/sample-shop')->assertOk()->assertDontSee('分類已關閉的商品');
        $this->get(self::PUBLIC_URL.'/shops/sample-shop/items/'.$hidden->id)->assertNotFound();
    }

    public function test_rejected_application_can_be_resubmitted_by_its_owner_and_slug_is_immutable(): void
    {
        $this->enable();
        $this->grant();
        $owner = $this->member();
        $shop = $this->shop($owner);
        $this->actingAs($this->administrator(), 'admin')->post(self::ADMIN_URL.'/'.$shop->id, ['action' => 'reject', 'revision' => 0, 'reason' => '請補齊介紹'])->assertRedirect();
        $this->assertSame('rejected', $shop->fresh()->status);
        $data = ['shop_name' => '補充後的店鋪', 'content' => '完整介紹', 'revision' => 1];
        $this->actingAs($owner, 'web')->postJson(self::MEMBER_URL, $data + ['shop_slug' => 'takeover'])->assertUnprocessable();
        $this->post(self::MEMBER_URL, $data)->assertRedirect();
        $this->assertDatabaseHas('seller_profiles', ['id' => $shop->id, 'status' => 'pending', 'revision' => 2, 'shop_slug' => 'sample-shop']);
    }

    public function test_bundled_shop_health_probe_checks_the_actual_shared_schema(): void
    {
        $this->enable();
        $this->assertSame(0, Artisan::call('forum:plugin-probe', ['plugin' => 'b2bmarket/shop']));
        $this->assertSame('pass', json_decode(Artisan::output(), true)['status']);
    }

    public function test_malformed_shop_identifiers_return_not_found_without_database_errors(): void
    {
        $this->enable();
        $this->actingAs($this->administrator(), 'admin');
        $this->assertSame(404, $this->postJson(self::ADMIN_URL.'/not-a-number', ['action' => 'approve', 'revision' => 0, 'reason' => '測試'])->status());
        $this->assertSame(404, $this->postJson(self::ADMIN_URL.'/9999999999999999999999999', ['action' => 'approve', 'revision' => 0, 'reason' => '測試'])->status());
    }

    private function enable(): void
    {
        DB::table('forum_plugins')->insert(['id' => 'b2bmarket/shop', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        config(['forum.rate_limit_store' => 'array']);
    }

    private function grant(): void
    {
        DB::table('forum_plugin_group_permissions')->insert(['plugin_id' => 'b2bmarket/shop', 'forum_group_id' => DB::table('forum_groups')->where('slug', 'member')->value('id'), 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function member(): User
    {
        return User::create(['name' => '店鋪測試會員', 'email' => Str::uuid().'@example.test', 'password' => 'ShopVisualTest123!', 'status' => 'active']);
    }

    private function administrator(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => '店鋪管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }

    private function application(): array
    {
        return ['shop_name' => '範例店鋪', 'shop_slug' => 'sample-shop', 'content' => '店鋪介紹', 'revision' => 0];
    }

    private function shop(User $owner, string $status = 'pending'): SellerProfile
    {
        return $owner->sellerProfile()->create(['shop_name' => '範例店鋪', 'shop_slug' => 'sample-shop', 'status' => $status, 'company_name' => 'private-company', 'tax_id' => 'private-tax']);
    }

    private function listing(User $owner, string $title, string $status): Listing
    {
        return $owner->listings()->create(['title' => $title, 'slug' => 'sample-product', 'listing_type' => 'SECOND_HAND', 'description' => '**說明**<script>alert(1)</script>', 'price' => 100, 'status' => $status, 'published_at' => now()->subMinute()]);
    }
}
