<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ForumReviewTest extends TestCase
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
        config(['forum.rate_limit_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
        DB::table('forum_boards')->where('slug', 'general')->update(['requires_review' => true]);
    }

    public function test_pending_thread_is_private_and_only_explicit_reviews_count_then_approval_publishes_once(): void
    {
        $author = $this->member();
        $this->actingAs($author, 'web')->post('/member/forum/general/threads', ['title' => '送審主題', 'content' => '尚未公開的正文'])->assertRedirect(route('forum.member.submissions'));
        $thread = DB::table('forum_threads')->where('title', '送審主題')->sole();
        $review = DB::table('forum_content_reviews')->sole();
        $this->assertSame('draft', $thread->status);
        $this->assertNull($thread->last_post_id);
        Auth::guard('web')->logout();
        $this->get('/forum/general/'.$thread->id.'-wrong')->assertNotFound();
        $this->get('/forum/general')->assertDontSee('送審主題');
        $this->get('/')->assertDontSee('送審主題');
        $this->get('/search?q=送審主題')->assertDontSee('尚未公開的正文');
        $this->actingAs($this->admin(), 'admin')->get('/admin/forum/reviews')->assertOk()->assertSee('尚未公開的正文');
        $this->resolve($review)->assertRedirect();
        $this->resolve($review)->assertConflict();
        $this->get('/forum/general/'.$thread->id.'-'.$thread->slug)->assertOk()->assertSee('尚未公開的正文');
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'status' => 'published', 'posts_count' => 0, 'last_post_id' => $review->post_id]);
        $this->assertDatabaseHas('forum_moderation_logs', ['action' => 'review.approve', 'target_id' => $review->post_id]);
    }

    public function test_reply_and_edit_wait_without_changing_public_content_or_counters(): void
    {
        DB::table('forum_boards')->where('slug', 'general')->update(['requires_review' => false]);
        $author = $this->member();
        $this->actingAs($author, 'web')->post('/member/forum/general/threads', ['title' => '已發布', 'content' => '原文'])->assertRedirect();
        $thread = DB::table('forum_threads')->sole();
        DB::table('forum_boards')->where('slug', 'general')->update(['requires_review' => true]);
        $base = '/member/forum/general/threads/'.$thread->id.'/posts';
        $this->patch($base.'/'.$thread->last_post_id, ['title' => '修改標題', 'content' => '待審新內容'])->assertRedirect(route('forum.member.submissions'));
        $edit = DB::table('forum_content_reviews')->sole();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'title' => '已發布']);
        $this->assertDatabaseHas('forum_posts', ['id' => $thread->last_post_id, 'content' => '原文']);
        $this->post($base, ['content' => '待審回覆'])->assertRedirect(route('forum.member.submissions'));
        $reply = DB::table('forum_content_reviews')->where('kind', 'reply')->sole();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'posts_count' => 0, 'last_post_id' => $thread->last_post_id]);
        $this->actingAs($this->admin(), 'admin');
        $this->resolve($edit)->assertRedirect();
        $this->resolve($reply)->assertRedirect();
        $this->assertDatabaseHas('forum_threads', ['id' => $thread->id, 'title' => '修改標題', 'posts_count' => 1, 'last_post_id' => $reply->post_id]);
    }

    public function test_reject_resubmit_withdraw_enforces_owner_revision_and_preview_sanitization(): void
    {
        $author = $this->member();
        $this->actingAs($author, 'web')->post('/member/forum/general/threads', ['title' => '所有權測試', 'content' => '第一版']);
        $review = DB::table('forum_content_reviews')->sole();
        $url = '/member/forum/submissions/'.$review->id;
        $this->actingAs($this->member(), 'web')->get('/member/forum/submissions')->assertOk()->assertDontSee('所有權測試');
        $this->deleteJson($url, ['revision' => 1])->assertNotFound();
        $this->patchJson($url, ['revision' => 1, 'content' => '偷改', 'title' => '偷改'])->assertNotFound();
        $this->postJson($url.'/preview', ['content' => '偷看'])->assertNotFound();
        $this->actingAs($this->admin(), 'admin');
        $this->resolve($review, 'reject')->assertRedirect();
        Auth::guard('admin')->logout();
        $this->actingAs($author, 'web');
        $this->patchJson($url, ['revision' => 1, 'content' => '過期', 'title' => '過期'])->assertConflict();
        $this->patch($url, ['revision' => 2, 'content' => '第二版', 'title' => '重新送審'])->assertRedirect();
        $this->postJson($url.'/preview', ['content' => "<script>alert(1)</script>\n\n**安全**"])->assertOk()->assertJsonPath('html', fn ($html) => trim($html) === '<p><strong>安全</strong></p>');
        $this->delete($url, ['revision' => 3])->assertRedirect();
        $this->assertDatabaseHas('forum_content_reviews', ['id' => $review->id, 'status' => 'withdrawn', 'revision' => 4]);
        $this->assertDatabaseCount('forum_content_reviews', 1);
    }

    public function test_scoped_moderator_and_revoked_author_cannot_approve_or_change_review_settings(): void
    {
        $author = $this->member();
        $this->actingAs($author, 'web')->post('/member/forum/general/threads', ['title' => '範圍測試', 'content' => '秘密']);
        $review = DB::table('forum_content_reviews')->sole();
        $moderator = $this->admin('moderator');
        DB::table('forum_moderator_scopes')->insert(['admin_id' => $moderator->id, 'all_boards' => false]);
        $this->actingAs($moderator, 'admin')->get('/admin/forum/reviews')->assertOk()->assertDontSee('秘密');
        $this->resolve($review)->assertNotFound();
        $board = DB::table('forum_boards')->where('slug', 'general')->value('id');
        $this->patchJson('/admin/forum/review-boards/'.$board, ['requires_review' => 0, 'reason' => '越權'])->assertForbidden();
        $author->update(['status' => 'banned']);
        $this->actingAs($this->admin(), 'admin');
        $this->resolve($review)->assertUnprocessable();
        $this->assertDatabaseHas('forum_content_reviews', ['id' => $review->id, 'status' => 'pending']);
    }

    private function resolve(object $review, string $action = 'approve'): TestResponse
    {
        return $this->patchJson('/admin/forum/reviews/'.$review->id, ['revision' => $review->revision, 'action' => $action, 'reason' => '測試審核']);
    }

    private function member(): User
    {
        return User::create(['name' => '送審測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
    }

    private function admin(string $role = 'super_admin'): Admin
    {
        return Admin::create(['name' => '審核測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }
}
