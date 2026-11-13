<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ListingImageTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_owner_can_upload_and_preview_images_with_the_first_as_cover(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing();
        $detail = route('member.listings.show', ['uuid' => $listing->uuid]);
        $upload = route('member.listings.images.store', ['uuid' => $listing->uuid]);

        $this->actingAs($listing->user)->get($detail)
            ->assertOk()
            ->assertSee('multipart/form-data');

        $file = $this->image();
        $this->post($upload, ['image' => $file, 'alt_text' => '商品正面'])
            ->assertRedirect($detail)
            ->assertSessionHas('success');
        $this->post($upload, ['image' => $this->image()])->assertRedirect($detail);

        [$first, $second] = $listing->images()->get()->all();
        $disk->assertExists([$first->path, $second->path]);
        $this->assertSame([0, 1], [$first->sort_order, $second->sort_order]);
        $this->assertTrue($first->is_cover);
        $this->assertFalse($second->is_cover);
        $this->assertSame([1, 1], [$first->width, $first->height]);

        $preview = route('member.listings.images.show', ['uuid' => $listing->uuid, 'image' => $first->id]);
        $this->get($detail)->assertOk()->assertSee($preview)->assertSee('商品正面')->assertSee('封面');
        $response = $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame($disk->get($first->path), $response->streamedContent());
    }

    public function test_guest_and_admin_guard_cannot_upload_as_members(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing();
        $upload = route('member.listings.images.store', ['uuid' => $listing->uuid]);

        $this->post($upload, ['image' => $this->image()])->assertRedirect(route('member.login'));

        $admin = Admin::query()->create([
            'name' => '商城測試管理員',
            'email' => 'admin@example.test',
            'password' => Str::random(32),
        ]);

        $this->actingAs($admin, 'admin')->post($upload, ['image' => $this->image()])
            ->assertRedirect(route('member.login'));

        $this->assertDatabaseEmpty('listing_images');
        $disk->assertDirectoryEmpty('listings');
    }

    public function test_inactive_member_cannot_upload(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing('suspended');

        $this->actingAs($listing->user)->post(
            route('member.listings.images.store', ['uuid' => $listing->uuid]),
            ['image' => $this->image()],
        )->assertRedirect(route('member.login'));

        $this->assertDatabaseEmpty('listing_images');
        $disk->assertDirectoryEmpty('listings');
    }

    public function test_a_member_cannot_upload_to_or_read_another_members_listing(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing();
        $otherListing = $this->listing();
        $path = "listings/{$listing->uuid}/existing.png";
        $file = $this->image();
        $disk->put($path, file_get_contents($file->getPathname()));
        $image = $listing->images()->create(['path' => $path]);

        $this->actingAs($otherListing->user)
            ->post(route('member.listings.images.store', ['uuid' => $listing->uuid]), ['image' => $this->image()])
            ->assertNotFound();
        $this->get(route('member.listings.images.show', ['uuid' => $listing->uuid, 'image' => $image->id]))
            ->assertNotFound();
        $this->get(route('member.listings.images.show', ['uuid' => $otherListing->uuid, 'image' => $image->id]))
            ->assertNotFound();

        $this->assertDatabaseCount('listing_images', 1);
        $this->assertSame([$path], $disk->allFiles('listings'));
    }

    public function test_upload_rejects_unsupported_or_oversized_files(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing();
        $upload = route('member.listings.images.store', ['uuid' => $listing->uuid]);
        $this->actingAs($listing->user);

        $this->postJson($upload, ['image' => UploadedFile::fake()->createWithContent('forged.png', '<script>test</script>')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson($upload, ['image' => $this->image()->size(10241)])
            ->assertUnprocessable()->assertJsonValidationErrors('image');

        $this->assertDatabaseEmpty('listing_images');
        $disk->assertDirectoryEmpty('listings');
    }

    public function test_upload_respects_listing_status_and_image_limit(): void
    {
        $disk = Storage::fake('local');
        $listing = $this->listing();
        $upload = route('member.listings.images.store', ['uuid' => $listing->uuid]);
        $this->actingAs($listing->user);

        $listing->update(['status' => Listing::STATUS_PUBLISHED]);
        $this->postJson($upload, ['image' => $this->image()])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', '此商品目前狀態不可上傳圖片。');

        $listing->update(['status' => Listing::STATUS_DRAFT]);
        foreach (range(1, 10) as $index) {
            $listing->images()->create(['path' => "existing-{$index}.png"]);
        }
        $this->postJson($upload, ['image' => $this->image()])->assertUnprocessable()
            ->assertJsonPath('errors.image.0', '每個商品最多只能上傳 10 張圖片。');

        $this->assertDatabaseCount('listing_images', 10);
        $disk->assertDirectoryEmpty('listings');
    }

    private function listing(string $status = 'active'): Listing
    {
        $user = User::query()->create([
            'name' => '商城測試會員',
            'email' => Str::uuid().'@example.test',
            'password' => Str::random(32),
            'status' => $status,
        ]);

        return $user->listings()->create([
            'title' => '測試商品',
            'slug' => 'test-listing',
            'listing_type' => Listing::TYPE_SECOND_HAND,
            'price' => 100,
        ]);
    }

    private function image(): File
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/l1sAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent('product.png', $png);
    }
}
