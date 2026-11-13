<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\StoreListingImageRequest;
use App\Services\Marketplace\ListingImageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberListingImageController extends Controller
{
    public function store(StoreListingImageRequest $request, ListingImageService $service, string $uuid): RedirectResponse
    {
        $user = $request->user('web');
        $listing = $user->listings()->where('uuid', $uuid)->firstOrFail();

        $service->store($user, $listing, $request->file('image'), $request->validated('alt_text'));

        return redirect()->route('member.listings.show', ['uuid' => $listing->uuid])
            ->with('success', '商品圖片上傳成功。');
    }

    public function show(Request $request, string $uuid, string $image): StreamedResponse
    {
        $imageId = filter_var($image, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($imageId === false, 404);

        $listing = $request->user('web')->listings()->where('uuid', $uuid)->firstOrFail();
        $listingImage = $listing->images()->findOrFail($imageId);

        $disk = Storage::disk('local');
        if (! $disk->exists($listingImage->path)) {
            $disk = Storage::disk('public');
            abort_unless($disk->exists($listingImage->path), 404);
        }

        $contentType = $disk->mimeType($listingImage->path);
        abort_unless(in_array($contentType, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($listingImage->path, headers: [
            'Content-Type' => $contentType,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
