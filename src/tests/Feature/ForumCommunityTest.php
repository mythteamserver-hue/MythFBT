<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumCommunityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['forum.rate_limit_store' => env('FORUM_TEST_RATE_STORE', 'array')]);
    }

    public function test_subscriptions_send_one_private_reply_notification_and_recheck_access(): void
    {
        $owner = $this->member();
        $writer = $this->member();
        $thread = $this->publish($owner);
        $subscribe = "/member/forum/engagement/{$thread}/subscription";
        $this->post($subscribe, ['enabled' => 1])->assertRedirect();
        $this->post($subscribe, ['enabled' => 1])->assertRedirect();
        $this->assertDatabaseCount('forum_thread_subscriptions', 1);
        $this->get('/member/forum/subscriptions')->assertOk()->assertSee('社群驗收');

        $this->actingAs($writer, 'web')->post($subscribe, ['enabled' => 1])->assertRedirect();
        $this->post("/member/forum/general/threads/{$thread}/posts", ['content' => '新回覆內容'])->assertRedirect();
        $notice = $owner->notifications()->sole();
        $this->assertSame(['thread_id', 'post_id'], array_keys($notice->data));
        $this->assertSame(0, $writer->notifications()->count());

        $read = "/member/notifications/{$notice->id}/read";
        $this->post($read)->assertNotFound();
        $this->actingAs($owner, 'web')->get('/member/notifications')->assertOk()->assertSee('社群驗收');
        $this->post($read)->assertRedirect('/member/notifications');
        $this->assertNotNull($notice->fresh()->read_at);

        DB::table('forum_boards')->where('slug', 'general')->update(['age_requirement' => 'verified']);
        $this->get('/member/notifications')->assertOk()->assertDontSee('社群驗收');
        $this->get('/member/forum/subscriptions')->assertOk()->assertDontSee('社群驗收');
        $this->post($subscribe, ['enabled' => 0])->assertRedirect();
        $this->assertDatabaseMissing('forum_thread_subscriptions', ['thread_id' => $thread, 'user_id' => $owner->id]);
    }

    public function test_reports_and_reactions_validate_targets_and_moderator_can_close_reports(): void
    {
        $thread = $this->publish($this->member());
        $post = DB::table('forum_threads')->where('id', $thread)->value('last_post_id');
        $prefix = "/member/forum/engagement/{$thread}";
        $this->postJson("{$prefix}/reaction/999999", ['reaction' => 'LIKE', 'enabled' => 1])->assertNotFound();
        foreach ([1, 1, 0] as $enabled) {
            $this->post("{$prefix}/reaction/{$post}", ['reaction' => 'HELPFUL', 'enabled' => $enabled])->assertRedirect();
        }
        $this->assertDatabaseCount('forum_reactions', 0);
        $this->post("{$prefix}/reaction", ['reaction' => 'THANKS', 'enabled' => 1])->assertRedirect();
        $this->assertDatabaseHas('forum_reactions', ['reactable_type' => 'thread', 'reactable_id' => $thread, 'reaction_type' => 'THANKS']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post("{$prefix}/report/{$post}", ['reason' => '內容待審查'])->assertRedirect();
        }
        $this->postJson("{$prefix}/report", ['reason' => '超過限額'])->assertTooManyRequests();
        $report = DB::table('forum_reports')->sole();
        $this->assertSame('post', $report->reportable_type);
        $this->get('/admin/forum/reports')->assertRedirect(route('admin.login'));

        $admin = Admin::query()->create([
            'name' => '測試版主', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32),
            'role' => 'moderator', 'status' => 'active',
        ]);
        $this->actingAs($admin, 'admin')->get('/admin/forum/reports')->assertOk()->assertSee('內容待審查');
        $this->patch("/admin/forum/reports/{$report->id}", ['status' => 'resolved', 'reason' => '已核查'])->assertRedirect();
        $this->assertDatabaseHas('forum_reports', ['id' => $report->id, 'status' => 'resolved', 'resolved_by_admin_id' => $admin->id]);
        $this->assertDatabaseHas('forum_moderation_logs', ['target_type' => 'report', 'target_id' => $report->id, 'reason' => '已核查']);
    }

    public function test_search_matches_chinese_replies_and_treats_wildcards_literally(): void
    {
        $thread = $this->publish($this->member());
        $this->post("/member/forum/general/threads/{$thread}/posts", ['content' => '繁體關鍵字 100%'])->assertRedirect();
        $this->get('/search?q='.urlencode('繁體關鍵'))->assertOk()->assertSee('社群驗收');
        $this->get('/search?q='.urlencode('%'))->assertOk()->assertSee('社群驗收');
        $this->get('/search?q=_')->assertOk()->assertDontSee('社群驗收');
        DB::table('forum_posts')->where('thread_id', $thread)->where('content', '繁體關鍵字 100%')->update(['status' => 'hidden']);
        $this->get('/search?q='.urlencode('繁體關鍵'))->assertOk()->assertDontSee('社群驗收');
        DB::table('forum_boards')->where('slug', 'general')->update(['age_requirement' => 'verified']);
        $this->get('/search?q='.urlencode('社群驗收'))->assertOk()->assertDontSee('/forum/general/'.$thread.'-');
    }

    private function publish(User $owner): int
    {
        $this->seed(ForumFoundationSeeder::class);
        $this->actingAs($owner, 'web')->post('/member/forum/general/threads', [
            'title' => '社群驗收', 'content' => '公開首篇',
        ])->assertRedirect();

        return DB::table('forum_threads')->sole()->id;
    }

    private function member(): User
    {
        return User::query()->create([
            'name' => '測試會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active',
        ]);
    }
}
