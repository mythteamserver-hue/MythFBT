<?php

namespace App\Services\Marketplace;

use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ListingImageService
{
    public const MAX_IMAGES = 10;

    public function store(User $user, Listing $listing, UploadedFile $file, ?string $altText = null): ListingImage
    {
        $storedPath = null;

        try {
            return DB::transaction(function () use ($user, $listing, $file, $altText, &$storedPath): ListingImage {
                $lockedListing = $user->listings()->lockForUpdate()->findOrFail($listing->id);

                if (! in_array($lockedListing->status, Listing::EDITABLE_STATUSES, true)) {
                    throw ValidationException::withMessages(['image' => '此商品目前狀態不可上傳圖片。']);
                }

                $images = $lockedListing->images()->reorder();
                if ((clone $images)->count() >= self::MAX_IMAGES) {
                    throw ValidationException::withMessages(['image' => '每個商品最多只能上傳 10 張圖片。']);
                }

                $dimensions = getimagesize($file->getPathname());
                if ($dimensions === false) {
                    throw ValidationException::withMessages(['image' => '無法讀取商品圖片。']);
                }

                $sortOrder = (clone $images)->max('sort_order');
                $hasCover = (clone $images)->where('is_cover', true)->exists();
                $storedPath = $file->store('listings/'.$lockedListing->uuid, 'local');
                if ($storedPath === false) {
                    throw new RuntimeException('Image storage failed.');
                }

                return $lockedListing->images()->create([
                    'path' => $storedPath,
                    'alt_text' => $altText,
                    'sort_order' => $sortOrder === null ? 0 : $sortOrder + 1,
                    'is_cover' => ! $hasCover,
                    'width' => $dimensions[0],
                    'height' => $dimensions[1],
                ]);
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath)) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $exception;
        }
    }
}
