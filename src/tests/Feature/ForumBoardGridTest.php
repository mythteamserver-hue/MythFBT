<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Services\Community\BoardArtwork;
use App\Services\Community\ForumImageAssets;
use B2BMarket\ForumCore\ForumAppearance;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Plugins\PluginRoutes;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ForumBoardGridTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_index_has_three_columns_and_art_for_every_seeded_board(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        DB::table('forum_plugins')->insert(['id' => 'b2bmarket/secondary-banner', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->get('/forum')->assertOk()->assertSee('data-board-columns="3"', false);
        foreach (DB::table('forum_boards')->pluck('slug') as $slug) {
            $response->assertSee('data-board-art="'.$slug.'"', false);
        }
        $this->assertSame(10, substr_count($response->getContent(), 'data-board-card'));
        $this->saveVisualFixture($response->getContent());
    }

    public function test_grid_columns_preview_draft_and_publish_use_the_existing_authorization_and_revision(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        $settings = array_replace(ForumAppearance::DEFAULTS, ['board_columns' => 5]);
        $this->postJson('/admin/forum/appearance/preview', $settings)->assertUnauthorized();
        $moderator = $this->administrator('moderator');
        $this->actingAs($moderator, 'admin')->postJson('/admin/forum/appearance/preview', $settings)->assertForbidden();
        $this->actingAs($this->administrator('admin'), 'admin')->get('/admin/forum/appearance')
            ->assertOk()->assertSee('name="board_columns"', false)->assertSee('每列 5 格');
        foreach ([2, 3, 4, 5] as $columns) {
            $this->post('/admin/forum/appearance/preview', array_replace($settings, ['board_columns' => $columns]))
                ->assertOk()->assertSee('data-board-columns="'.$columns.'"', false);
        }
        $this->post('/admin/forum/appearance', $settings + ['action' => 'draft', 'revision' => 0])->assertRedirect();
        $this->get('/forum')->assertSee('data-board-columns="3"', false);
        $this->post('/admin/forum/appearance', $settings + ['action' => 'publish', 'revision' => 1])->assertRedirect();
        $this->get('/forum')->assertSee('data-board-columns="5"', false);
        $this->post('/admin/forum/appearance', array_replace($settings, ['board_columns' => 2, 'action' => 'publish', 'revision' => 0]))->assertSessionHasErrors('revision');
        $this->get('/forum')->assertSee('data-board-columns="5"', false);
    }

    public function test_invalid_column_values_are_rejected_without_publishing(): void
    {
        $this->actingAs($this->administrator('super_admin'), 'admin');
        foreach ([0, 1, 6, '3; color:red', 2.5] as $value) {
            $this->postJson('/admin/forum/appearance', array_replace(ForumAppearance::DEFAULTS, ['board_columns' => $value, 'action' => 'publish', 'revision' => 0]))
                ->assertUnprocessable()->assertJsonValidationErrors('board_columns');
        }
        $this->assertDatabaseCount('forum_settings', 0);
    }

    public function test_board_art_fallbacks_do_not_require_database_updates_and_unsafe_asset_names_are_not_served(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        $board = ForumBoard::where('slug', 'guides')->firstOrFail();
        $this->assertSame('guides', BoardArtwork::forBoard($board)['id']);
        $board->slug = 'new-custom-board';
        $this->assertSame('general', BoardArtwork::forBoard($board)['id']);
        $this->get('/extensions/b2bmarket/secondary-banner/board-art/board-icons')->assertNotFound();
        DB::table('forum_plugins')->insert(['id' => 'b2bmarket/secondary-banner', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $response = $this->get('/extensions/b2bmarket/secondary-banner/board-art/board-icons')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->withHeader('If-None-Match', $response->headers->get('ETag'))->get('/extensions/b2bmarket/secondary-banner/board-art/board-icons')->assertStatus(304);
        $this->flushHeaders();
        $this->get('/extensions/b2bmarket/secondary-banner/board-art/unknown')->assertNotFound();
    }

    private function administrator(string $role): Admin
    {
        return Admin::create(['name' => '版面配置測試', 'email' => Str::uuid().'@example.test', 'password' => Str::random(32), 'role' => $role, 'status' => 'active']);
    }

    public function test_administrators_can_discover_builtin_board_art_keys_and_subboard_grids_use_the_published_column_count(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        $this->actingAs($this->administrator('super_admin'), 'admin')->get('/admin/forum/boards')
            ->assertOk()->assertSee('list="board-icon-presets"', false)->assertSee('教學書與羽筆');
        $parent = DB::table('forum_boards')->where('slug', 'marketplace')->value('id');
        DB::table('forum_boards')->where('id', $parent)->update(['children_layout' => 'grid']);
        DB::table('forum_boards')->whereIn('slug', ['second-hand', 'proxy'])->update(['parent_id' => $parent]);
        $settings = array_replace(ForumAppearance::DEFAULTS, ['board_columns' => 4, 'revision' => 0, 'action' => 'publish']);
        $this->post('/admin/forum/appearance', $settings)->assertRedirect();
        $this->get('/forum/marketplace')->assertOk()->assertSee('data-subboard-columns="4"', false)->assertSee('二手交易心得')->assertSee('代購交流');
    }

    private function saveVisualFixture(string $html): void
    {
        if (! env('FORUM_GRID_VISUALS')) {
            return;
        }
        $directory = storage_path('app/grid-qa');
        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        foreach (BoardArtwork::files() as $asset => $file) {
            if ($asset === 'board-icons') {
                continue;
            }
            $response = app(ForumImageAssets::class)->response(resource_path('community/'.$file), 500, 170);
            copy($response->getFile()->getPathname(), $directory.'/'.$file);
            $url = route(PluginRoutes::name('b2bmarket/secondary-banner', 'public', 'board-art'), ['asset' => $asset]);
            $html = str_replace($url, './'.$file, $html);
        }
        file_put_contents($directory.'/forum.html', $html);
    }

    public function test_each_default_board_uses_a_distinct_wide_plaque_with_revalidation_and_plugin_checks(): void
    {
        $this->seed(ForumFoundationSeeder::class);
        DB::table('forum_plugins')->insert(['id' => 'b2bmarket/secondary-banner', 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $assets = [];
        foreach (ForumBoard::all() as $board) {
            $art = BoardArtwork::forBoard($board);
            $expected = $board->slug === 'official' ? 'official-announcement' : 'board-'.$board->slug;
            $this->assertSame($expected, $art['asset']);
            $assets[] = $art['asset'];
            $response = $this->get('/extensions/b2bmarket/secondary-banner/board-art/'.$art['asset'])->assertOk()->assertHeader('Content-Type', 'image/png');
            [$width, $height] = getimagesize($response->baseResponse->getFile()->getPathname());
            $this->assertLessThanOrEqual(500, $width);
            $this->assertLessThanOrEqual(170, $height);
            $this->assertGreaterThan(2.7, $width / $height);
            $this->assertLessThan(3.2, $width / $height);
        }
        $this->assertCount(10, array_unique($assets));
        $url = '/extensions/b2bmarket/secondary-banner/board-art/board-updates';
        $etag = $this->get($url)->assertOk()->headers->get('ETag');
        $this->withHeader('If-None-Match', $etag)->get($url)->assertStatus(304);
        DB::table('forum_plugins')->where('id', 'b2bmarket/secondary-banner')->update(['enabled' => false]);
        $this->get($url)->assertNotFound();
    }
}
