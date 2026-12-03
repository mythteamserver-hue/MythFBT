<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use App\Services\Community\AwardForumExperience;
use App\Services\Community\MemberCards;
use B2BMarket\ForumCore\Events\ForumContentPublished;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MemberCardsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/forum/member-cards';

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
        foreach (['b2bmarket/member-cards', 'b2bmarket/secondary-banner'] as $id) {
            DB::table('forum_plugins')->insert(['id' => $id, 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('forum_plugin_role_permissions')->insert(['plugin_id' => $id, 'admin_role' => 'admin', 'permission' => 'manage', 'allowed' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_CARDS_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_cards_test_20261128', DB::connection()->getDatabaseName());
        }
    }

    public function test_admin_management_page_exists_and_is_protected_by_backend_roles(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $this->assertSame(200, $this->get(self::URL)->status());
        $this->get(self::URL)->assertSee('HP／MP／EXP')->assertSee('稱號與勳章');
        $this->actingAs($this->admin('moderator'), 'admin')->get(self::URL)->assertForbidden();
    }

    public function test_only_super_admin_changes_rules_and_stale_forms_are_rejected(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->postJson(self::URL.'/settings', $this->rules())->assertForbidden();
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/settings', $this->rules())->assertRedirect();
        $this->postJson(self::URL.'/settings', $this->rules())->assertConflict();
        $this->postJson(self::URL.'/settings', array_replace($this->rules(), ['revision' => 1, 'hp_color' => 'url(javascript:alert(1))']))->assertUnprocessable();
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'member_cards.settings']);
    }

    public function test_stats_are_bounded_revision_checked_and_not_writable_by_members(): void
    {
        $member = $this->member();
        $url = self::URL.'/members/'.$member->id.'/stats';
        $data = ['hp' => 75, 'hp_max' => 120, 'mp' => 35, 'mp_max' => 80, 'exp' => 250, 'revision' => 0, 'reason' => '測試調整'];
        $this->actingAs($member, 'web')->postJson($url, $data)->assertUnauthorized();
        $this->actingAs($this->admin('admin'), 'admin')->post($url, $data)->assertRedirect();
        $this->postJson($url, $data)->assertConflict();
        $this->postJson($url, array_replace($data, ['revision' => 1, 'hp' => 121]))->assertUnprocessable();
        $card = app(MemberCards::class)->cards([$member->id])[$member->id];
        $this->assertSame(3, $card['level']);
        $this->assertSame(50, $card['bars']['exp']['value']);
        $this->assertSame(75, $card['bars']['hp']['value']);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'member_cards.stats', 'target_id' => $member->id]);
    }

    public function test_decorations_are_uploaded_granted_expired_revoked_and_never_change_permissions(): void
    {
        Storage::fake('local');
        $member = $this->member();
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/decorations', $this->decoration() + ['image' => $this->png()])->assertRedirect();
        $id = DB::table('forum_decorations')->value('id');
        $grant = ['action' => 'grant', 'decoration_id' => $id, 'expires_at' => now()->addDay()->format('Y-m-d H:i:s'), 'sort_order' => 0, 'reason' => '活動獎勵'];
        $url = self::URL.'/members/'.$member->id.'/decorations';
        $this->post($url, $grant)->assertRedirect();
        $this->assertSame('社群先鋒', app(MemberCards::class)->cards([$member->id])[$member->id]['decorations'][0]['name']);
        $this->get('/forum/member-card-assets/'.$id)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame('active', $member->fresh()->status);
        $this->assertDatabaseMissing('admins', ['email' => $member->email]);
        $this->travel(2)->days();
        $this->assertSame([], app(MemberCards::class)->cards([$member->id])[$member->id]['decorations']);
        $this->travelBack();
        $this->post($url, array_replace($grant, ['action' => 'revoke']))->assertRedirect();
        $this->assertSame([], app(MemberCards::class)->cards([$member->id])[$member->id]['decorations']);
    }

    public function test_disabled_badges_and_unsafe_images_are_not_served(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin(), 'admin')->postJson(self::URL.'/decorations', $this->decoration() + ['image' => UploadedFile::fake()->createWithContent('evil.svg', '<svg onload="alert(1)"></svg>')])->assertUnprocessable();
        $this->post(self::URL.'/decorations', $this->decoration() + ['image' => $this->png()])->assertRedirect();
        $item = DB::table('forum_decorations')->first();
        $this->patch(self::URL.'/decorations/'.$item->id, array_replace($this->decoration(), ['is_active' => 0, 'revision' => 0]))->assertRedirect();
        $this->get('/forum/member-card-assets/'.$item->id)->assertNotFound();
    }

    public function test_author_cards_show_all_bars_without_exposing_private_profile_fields(): void
    {
        $member = $this->member();
        $member->profile()->create(['display_name' => '私人暱稱', 'phone' => 'private-phone', 'bio' => 'private-biography']);
        $this->publish($member);
        $thread = DB::table('forum_threads')->first();
        $response = $this->get('/forum/general/'.$thread->id.'-'.$thread->slug);
        $response->assertOk()->assertSee('HP')->assertSee('MP')->assertSee('EXP')->assertDontSee($member->email)->assertDontSee('private-phone')->assertDontSee('private-biography')->assertDontSee('私人暱稱');
        $member->profile->forceFill(['is_public' => true])->save();
        $this->get('/members/'.$member->uuid)->assertOk()->assertSee('HP')->assertSee('私人暱稱');
    }

    public function test_experience_is_awarded_once_per_published_post_and_daily_cap_is_enforced(): void
    {
        $member = $this->member();
        $this->publish($member);
        $thread = DB::table('forum_threads')->first();
        $post = DB::table('forum_posts')->first();
        $this->assertDatabaseHas('forum_member_stats', ['user_id' => $member->id, 'exp' => 10]);
        app(AwardForumExperience::class)->handle(new ForumContentPublished($thread->id, $post->id, true));
        $this->assertSame(10, (int) DB::table('forum_member_stats')->where('user_id', $member->id)->value('exp'));
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/settings', array_replace($this->rules(), ['daily_cap' => 11]))->assertRedirect();
        $this->actingAs($member, 'web')->post('/member/forum/general/threads/'.$thread->id.'/posts', ['content' => '有效回覆'])->assertRedirect();
        $this->assertSame(11, (int) DB::table('forum_member_stats')->where('user_id', $member->id)->value('exp'));
        $this->assertSame(2, DB::table('forum_exp_events')->count());
    }

    public function test_pending_posts_only_receive_experience_after_approval(): void
    {
        DB::table('forum_boards')->where('slug', 'general')->update(['requires_review' => true]);
        $member = $this->member();
        $this->publish($member);
        $this->assertDatabaseMissing('forum_member_stats', ['user_id' => $member->id]);
        $review = DB::table('forum_content_reviews')->first();
        $this->actingAs($this->admin(), 'admin')->patch('/admin/forum/reviews/'.$review->id, ['action' => 'approve', 'revision' => $review->revision, 'reason' => '通過'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('forum_member_stats', ['user_id' => $member->id, 'exp' => 10]);
    }

    public function test_card_loading_is_batched_and_reading_does_not_create_stat_records(): void
    {
        $members = collect(range(1, 8))->map(fn () => $this->member());
        DB::enableQueryLog();
        $cards = app(MemberCards::class)->cards($members->pluck('id')->all());
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(8, $cards);
        $this->assertLessThanOrEqual(7, count($queries));
        $this->assertSame(0, DB::table('forum_member_stats')->count());
    }

    public function test_switches_disable_public_cards_and_automatic_experience(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/settings', array_replace($this->rules(), ['enabled' => 0, 'auto_exp' => 0]))->assertRedirect()->assertSessionHasNoErrors();
        $member = $this->member();
        $this->publish($member);
        $this->assertSame([], app(MemberCards::class)->cards([$member->id]));
        $this->assertDatabaseMissing('forum_member_stats', ['user_id' => $member->id]);
    }

    public function test_single_title_is_replaced_without_granting_authorization(): void
    {
        $member = $this->member();
        $this->actingAs($this->admin(), 'admin');
        foreach (['初級稱號', '進階稱號'] as $name) {
            $this->post(self::URL.'/decorations', array_replace($this->decoration(), ['kind' => 'title', 'name' => $name]))->assertRedirect()->assertSessionHasNoErrors();
            $id = DB::table('forum_decorations')->where('name', $name)->value('id');
            $this->post(self::URL.'/members/'.$member->id.'/decorations', ['action' => 'grant', 'decoration_id' => $id, 'sort_order' => 0, 'reason' => '更換稱號'])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1, DB::table('forum_member_decorations')->where('user_id', $member->id)->count());
        $this->assertSame('進階稱號', app(MemberCards::class)->cards([$member->id])[$member->id]['decorations'][0]['name']);
        $this->assertDatabaseMissing('forum_group_members', ['user_id' => $member->id]);
    }

    public function test_admin_cannot_edit_templates_and_bad_identifiers_are_safe(): void
    {
        $this->actingAs($this->admin('admin'), 'admin')->postJson(self::URL.'/decorations', $this->decoration())->assertForbidden();
        $this->postJson(self::URL.'/members/not-a-number/stats', [])->assertNotFound();
        $this->get('/forum/member-card-assets/99999999999999999999999999')->assertNotFound();
        $this->actingAs($this->admin('moderator'), 'admin')->postJson(self::URL.'/members/1/stats', [])->assertForbidden();
    }

    public function test_rolled_back_publication_does_not_award_experience(): void
    {
        $member = $this->member();
        DB::beginTransaction();
        $this->publish($member);
        DB::rollBack();
        $this->assertDatabaseMissing('forum_member_stats', ['user_id' => $member->id]);
        $this->assertSame(0, DB::table('forum_exp_events')->count());
    }

    public function test_existing_decoration_kind_cannot_be_changed_to_bypass_single_title_rule(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/decorations', $this->decoration())->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('forum_decorations')->value('id');
        $this->patchJson(self::URL.'/decorations/'.$id, array_replace($this->decoration(), ['kind' => 'title', 'revision' => 0]))->assertUnprocessable();
        $this->assertDatabaseHas('forum_decorations', ['id' => $id, 'kind' => 'badge']);
    }

    public function test_custom_medal_dimensions_are_saved_validated_and_preserved_on_legacy_edits(): void
    {
        $this->actingAs($this->admin(), 'admin')->post(self::URL.'/decorations', $this->decoration() + ['display_width' => 48, 'display_height' => 64])->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('forum_decorations')->value('id');
        $this->assertDatabaseHas('forum_decorations', ['id' => $id, 'display_width' => 48, 'display_height' => 64]);
        $this->patch(self::URL.'/decorations/'.$id, $this->decoration() + ['revision' => 0])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('forum_decorations', ['id' => $id, 'display_width' => 48, 'display_height' => 64]);
        $this->patchJson(self::URL.'/decorations/'.$id, $this->decoration() + ['revision' => 1, 'display_width' => 9999])->assertUnprocessable();
        $member = $this->member();
        $this->post(self::URL.'/members/'.$member->id.'/decorations', ['action' => 'grant', 'decoration_id' => $id, 'sort_order' => 0, 'reason' => '自製獎牌'])->assertRedirect();
        $medal = app(MemberCards::class)->cards([$member->id])[$member->id]['decorations'][0];
        $this->assertSame(48, $medal['display_width']);
        $this->assertSame(64, $medal['display_height']);
        $this->get(self::URL)->assertOk()->assertSee('data-decoration-editor', false);
    }

    private function rules(): array
    {
        return ['revision' => 0, 'enabled' => 1, 'auto_exp' => 1, 'hp_default' => 100, 'mp_default' => 100, 'exp_per_level' => 100, 'thread_exp' => 10, 'reply_exp' => 2, 'daily_cap' => 50,
            'show_hp' => 1, 'show_mp' => 1, 'show_exp' => 1, 'hp_color' => '#ce4055', 'mp_color' => '#3478c4', 'exp_color' => '#8055ba', 'reason' => '設定成長規則'];
    }

    private function decoration(): array
    {
        return ['name' => '社群先鋒', 'kind' => 'badge', 'color' => '#173b64', 'background' => '#e8f2fa', 'sort_order' => 0, 'is_active' => 1, 'reason' => '建立活動牌子'];
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('badge.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII='));
    }

    private function publish(User $member): void
    {
        config(['forum.rate_limit_store' => 'array']);
        $this->actingAs($member, 'web')->post('/member/forum/general/threads', ['title' => '會員卡片測試', 'content' => '測試發文'])->assertRedirect();
    }

    private function member(): User
    {
        return User::create(['name' => '會員卡片測試者', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => '會員卡片管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }
}
