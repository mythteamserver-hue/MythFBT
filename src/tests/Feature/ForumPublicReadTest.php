<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumPublicReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_exclude_private_boards_and_unpublished_content(): void
    {
        $publicBoard = $this->board('general');
        $this->board('members', minimumRole: 'member');
        $this->board('inactive', boardActive: false);
        $this->board('inactive-category', categoryActive: false);

        $thread = $this->thread($publicBoard, 'welcome');
        $this->postContent($thread, '**公開正文** [危險連結](javascript:alert%281%29) <img src=x onerror=alert(1)>');
        $this->postContent($thread, '公開回覆');
        $this->postContent($thread, '隱藏回覆', ['status' => 'hidden']);

        $draft = $this->thread($publicBoard, 'draft', ['status' => 'draft']);
        $future = $this->thread($publicBoard, 'future', ['published_at' => now()->addDay()]);
        $this->postContent($draft, '草稿');
        $this->postContent($future, '排程內容');

        $this->get('/forum')->assertOk()->assertSee('general')
            ->assertDontSee('members')->assertDontSee('inactive')
            ->assertViewHas('categories', function ($categories) use ($publicBoard): bool {
                $board = $categories->getCollection()->flatMap->boards->firstWhere('id', $publicBoard);

                return $board && $board->visible_threads_count === 1 && $board->latest_visible_at !== null;
            });
        foreach (['members', 'inactive', 'inactive-category'] as $slug) {
            $this->get("/forum/{$slug}")->assertNotFound();
        }
        $this->get('/forum/general')->assertOk()->assertSee('welcome')->assertDontSee('draft')->assertDontSee('future');
        $this->get("/forum/general/{$draft}-wrong")->assertNotFound();
        $this->get("/forum/general/{$future}-future")->assertNotFound();
        $this->get("/forum/general/{$thread}-outdated")
            ->assertStatus(301)->assertRedirect("/forum/general/{$thread}-welcome");
        $this->get("/forum/general/{$thread}-welcome")->assertOk()
            ->assertSee('<strong>公開正文</strong>', false)->assertSee('公開回覆')
            ->assertDontSee('隱藏回覆')->assertDontSee('javascript:')->assertDontSee('onerror=');
    }

    public function test_visible_replies_cannot_expose_threads_with_hidden_or_deleted_opening_posts(): void
    {
        $board = $this->board('general');
        foreach ([['status' => 'hidden'], ['deleted_at' => now()]] as $index => $opening) {
            $slug = "private-{$index}";
            $thread = $this->thread($board, $slug);
            $this->postContent($thread, '非公開正文', $opening);
            $this->postContent($thread, '公開回覆');
            $this->get("/forum/general/{$thread}-old")->assertNotFound();
            $this->get('/forum/general')->assertOk()->assertDontSee($slug);
        }
    }

    public function test_board_lists_pinned_threads_first_and_locked_threads_remain_readable(): void
    {
        $board = $this->board('general');
        $pinned = $this->thread($board, 'pinned-topic', [
            'is_pinned' => true, 'status' => 'locked', 'published_at' => now()->subDays(2),
        ]);
        $latest = $this->thread($board, 'new-topic');
        $this->postContent($pinned, '已鎖定的正文');
        $this->postContent($latest, '最新主題的正文');

        $this->get('/forum/general')->assertOk()->assertSeeInOrder(['pinned-topic', 'new-topic']);
        $this->get("/forum/general/{$pinned}-pinned-topic")->assertOk()->assertSee('此主題已鎖定。');
    }

    private function board(string $slug, string $minimumRole = 'guest', bool $boardActive = true, bool $categoryActive = true): int
    {
        $category = DB::table('forum_categories')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'name' => $slug, 'slug' => $slug, 'is_active' => $categoryActive,
        ]);

        return DB::table('forum_boards')->insertGetId([
            'uuid' => Str::uuid()->toString(), 'forum_category_id' => $category, 'name' => $slug,
            'slug' => $slug, 'minimum_role' => $minimumRole, 'is_active' => $boardActive,
        ]);
    }

    private function thread(int $board, string $slug, array $attributes = []): int
    {
        DB::table('users')->insertOrIgnore(['id' => 1, 'name' => '測試會員', 'email' => 'reader@example.test', 'password' => 'test-only']);

        return DB::table('forum_threads')->insertGetId($attributes + [
            'uuid' => Str::uuid()->toString(), 'forum_board_id' => $board, 'user_id' => 1,
            'title' => $slug, 'slug' => $slug, 'status' => 'published', 'published_at' => now(),
        ]);
    }

    private function postContent(int $thread, string $content, array $attributes = []): void
    {
        DB::table('forum_posts')->insert($attributes + [
            'uuid' => Str::uuid()->toString(), 'thread_id' => $thread, 'user_id' => 1, 'content' => $content,
        ]);
    }
}
