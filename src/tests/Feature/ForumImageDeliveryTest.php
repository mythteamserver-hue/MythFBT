<?php

namespace Tests\Feature;

use App\Services\Community\DecorationCatalog;
use Database\Seeders\ForumFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ForumImageDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function beforeRefreshingDatabase(): void
    {
        if (env('FORUM_IMAGES_PG_TEST')) {
            $this->assertSame('pgsql', DB::getDriverName());
            $this->assertSame('b2bmarket_image_test_20261129', DB::connection()->getDatabaseName());
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ForumFoundationSeeder::class);
        Storage::fake('local');
        foreach (['b2bmarket/secondary-banner', 'b2bmarket/member-cards'] as $id) {
            DB::table('forum_plugins')->insert(['id' => $id, 'version' => '1.0.0', 'enabled' => true, 'settings' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_builtin_images_revalidate_without_retransmitting_unchanged_bytes(): void
    {
        foreach (['/extensions/b2bmarket/secondary-banner/board-art/official-announcement', '/forum/member-card-builtin/star', '/forum/member-card-builtin/myth'] as $url) {
            $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
            $etag = $response->headers->get('ETag');
            $this->assertNotEmpty($etag);
            $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
            $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->withHeader('If-None-Match', $etag)->get($url)->assertStatus(304);
            $this->flushHeaders();
        }
    }

    public function test_decorations_share_one_download_url_per_atlas(): void
    {
        $medals = [];
        $titles = [];
        foreach (DecorationCatalog::all() as $id => $asset) {
            $url = DecorationCatalog::art($id)['url'];
            if ($asset['kind'] === 'badge') {
                $medals[] = $url;
            } else {
                $titles[] = $url;
            }
        }
        $this->assertCount(1, array_unique($medals));
        $this->assertCount(1, array_unique($titles));
        $this->assertNotSame($medals[0], $titles[0]);
    }

    public function test_disabled_plugins_reject_even_matching_cached_etags(): void
    {
        $url = '/extensions/b2bmarket/secondary-banner/board-art/official-announcement';
        $etag = $this->get($url)->assertOk()->headers->get('ETag');
        DB::table('forum_plugins')->where('id', 'b2bmarket/secondary-banner')->update(['enabled' => false]);
        $this->withHeader('If-None-Match', $etag)->get($url)->assertNotFound();
        $url = '/forum/member-card-builtin/star';
        $etag = $this->get($url)->assertOk()->headers->get('ETag');
        DB::table('forum_plugins')->where('id', 'b2bmarket/member-cards')->update(['enabled' => false]);
        $this->withHeader('If-None-Match', $etag)->get($url)->assertNotFound();
    }

    public function test_gd_serves_small_alpha_preserving_derivatives_and_reuses_them(): void
    {
        if (! function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD resizing is verified in the production PHP container.');
        }
        $url = '/extensions/b2bmarket/secondary-banner/board-art/official-announcement';
        $response = $this->get($url)->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        [$width,$height] = getimagesize($path);
        $this->assertLessThanOrEqual(500, $width);
        $this->assertLessThanOrEqual(170, $height);
        $this->assertLessThan(400000, filesize($path));
        $image = imagecreatefrompng($path);
        $this->assertSame(127, (imagecolorat($image, 0, 0) >> 24) & 127);
        $mtime = filemtime($path);
        $next = $this->get($url)->assertOk();
        $this->assertSame($path, $next->baseResponse->getFile()->getPathname());
        $this->assertSame($mtime, filemtime($path));
        $this->assertSame($response->headers->get('ETag'), $next->headers->get('ETag'));
    }
}
