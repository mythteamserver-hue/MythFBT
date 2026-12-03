<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use B2BMarket\ForumCore\ForumEditorAssets;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['forum.rate_limit_store' => 'array']);
        $this->seed(ForumFoundationSeeder::class);
    }

    public function test_editor_assets_are_versioned_public_and_reject_unknown_files(): void
    {
        $response = $this->get(ForumEditorAssets::url('editor.js'))->assertOk()
            ->assertHeader('Content-Type', 'text/javascript; charset=utf-8')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->get(ForumEditorAssets::url('editor.css'))->assertOk();
        $this->get(ForumEditorAssets::url('LICENSES.txt'))->assertOk();
        $this->get('/forum-assets/editor/editor.js?v=outdated')->assertNotFound();
        $this->get('/forum-assets/editor/.env?v=invalid')->assertNotFound();
        $this->get('/forum-assets/editor/editor.js')->assertNotFound();
        $this->actingAs($this->admin('admin'), 'admin')->get('/admin/forum/publish')->assertOk()
            ->assertSee('data-forum-editor', false)->assertSee(ForumEditorAssets::url('editor.js'));
    }

    public function test_member_preview_uses_safe_markdown_without_saving_content(): void
    {
        $url = '/member/forum/editor/general/preview';
        $this->postJson($url, ['content' => '預覽'])->assertUnauthorized();
        $this->actingAs($this->member(), 'web');
        $source = "## 預覽標題\n\n**粗體** 與 *斜體*\n\n> 引用\n\n- 清單\n\n<script>alert(1)</script>\n\n[危險](javascript:alert%281%29)";
        $response = $this->postJson($url, ['content' => $source])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $html = $response->json('html');
        $this->assertStringContainsString('<h2>預覽標題</h2>', $html);
        $this->assertStringContainsString('<strong>粗體</strong>', $html);
        $this->assertStringContainsString('<em>斜體</em>', $html);
        $this->assertStringContainsString('<blockquote>', $html);
        $this->assertStringContainsString('<ul>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertDatabaseCount('forum_threads', 0);
        $this->assertDatabaseCount('forum_posts', 0);
        $this->postJson($url, ['content' => str_repeat('字', 20001)])->assertUnprocessable();
        $this->postJson($url, ['content' => ''])->assertOk()->assertJsonPath('html', '');
        $this->get('/forum/general')->assertOk();
    }

    public function test_preview_respects_board_access_locked_threads_and_post_ownership(): void
    {
        $member = $this->member();
        $this->actingAs($member, 'web');
        $this->post('/member/forum/general/threads', ['title' => '編輯驗收', 'content' => '原始正文'])->assertRedirect();
        $thread = DB::table('forum_threads')->sole();
        $url = '/member/forum/editor/general/preview';
        $context = ['thread_id' => $thread->id, 'post_id' => $thread->last_post_id, 'content' => '編輯預覽'];
        $this->postJson($url, $context)->assertOk();
        $this->actingAs($this->member(), 'web')->postJson($url, $context)->assertNotFound();
        $this->actingAs($member, 'web');
        DB::table('forum_threads')->where('id', $thread->id)->update(['is_locked' => true]);
        $this->postJson($url, $context)->assertForbidden();
        DB::table('forum_threads')->where('id', $thread->id)->update(['is_locked' => false]);
        DB::table('forum_boards')->where('slug', 'general')->update(['is_read_only' => true]);
        $this->postJson($url, $context)->assertForbidden();
        DB::table('forum_boards')->where('slug', 'general')->update(['is_read_only' => false, 'age_requirement' => 'declared']);
        $this->postJson($url, $context)->assertNotFound();
        $this->post('/member/forum/age-declaration', ['adult' => 1])->assertRedirect();
        $preview = $this->postJson($url, array_replace($context, ['content' => '![受限圖片](https://example.test/image.png)']))->assertOk();
        $this->assertStringNotContainsString('<img', $preview->json('html'));
        $this->assertStringNotContainsString('https://example.test/image.png', $preview->json('html'));
        $this->assertDatabaseHas('forum_posts', ['id' => $thread->last_post_id, 'content' => '原始正文']);
    }

    public function test_official_preview_uses_existing_admin_guard_and_board_policy(): void
    {
        $url = '/admin/forum/editor/preview';
        $data = ['type' => 'ANNOUNCEMENT', 'content' => '**官方預覽**'];
        $this->postJson($url, $data)->assertUnauthorized();
        $this->actingAs($this->admin('moderator'), 'admin')->postJson($url, $data)->assertForbidden();
        $this->actingAs($this->admin('admin'), 'admin')->postJson($url, $data)->assertOk()->assertJsonPath('html', "<p><strong>官方預覽</strong></p>\n");
        $this->assertDatabaseCount('forum_threads', 0);
        DB::table('forum_boards')->where('slug', 'official')->update(['age_requirement' => 'verified']);
        $this->postJson($url, $data)->assertUnprocessable();
    }

    public function test_preview_has_its_own_rate_limit_without_consuming_post_quota(): void
    {
        $this->actingAs($this->member(), 'web');
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->postJson('/member/forum/editor/general/preview', ['content' => '預覽'])->assertOk();
        }
        $this->postJson('/member/forum/editor/general/preview', ['content' => '預覽'])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->post('/member/forum/general/threads', ['title' => '仍可發文', 'content' => '正文'])->assertRedirect();
        $this->assertDatabaseCount('forum_threads', 1);
    }

    private function member(): User
    {
        return User::query()->create(['name' => '編輯測試會員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active']);
    }

    private function admin(string $role): Admin
    {
        return Admin::query()->create(['name' => '編輯測試管理員', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'status' => 'active', 'role' => $role]);
    }
}
