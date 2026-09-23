<?php

namespace App\Services\Marketplace;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ListingDraftService
{
    public function create(
        User $user,
        array $data
    ): Listing {
        return DB::transaction(
            function () use ($user, $data): Listing {

                $listingType = $data['listing_type'];

                $itemCondition = in_array(
                    $listingType,
                    [
                        Listing::TYPE_SECOND_HAND,
                        Listing::TYPE_NEW,
                    ],
                    true
                )
                    ? ($data['item_condition'] ?? null)
                    : null;

                $listing = new Listing();

                $listing->user_id = $user->id;
                $listing->category_id = $data['category_id'] ?? null;

                $listing->listing_type = $listingType;
                $listing->item_condition = $itemCondition;

                $listing->title = trim($data['title']);

                $listing->slug = $this->makeSlug(
                    $listing->title
                );

                $listing->description =
                    $data['description'] ?? null;

                $listing->price = $data['price'];

                $listing->currency =
                    $data['currency'] ?? 'TWD';

                $listing->quantity =
                    $data['quantity'];

                $listing->is_negotiable =
                    (bool) ($data['is_negotiable'] ?? false);

                $listing->city =
                    $data['city'] ?? null;

                $listing->district =
                    $data['district'] ?? null;


                // Security:
                // 前端不得自行指定這些欄位
                $listing->status =
                    Listing::STATUS_DRAFT;

                $listing->views_count = 0;

                $listing->published_at = null;
                $listing->sold_at = null;


                $listing->save();

                return $listing->fresh();
            }
        );
    }


    private function makeSlug(
        string $title
    ): string {

        $base = Str::slug($title);

        if ($base === '') {
            $base = 'listing';
        }

        $base = Str::limit(
            $base,
            150,
            ''
        );

        return $base
            . '-'
            . Str::lower(
                Str::random(8)
            );
    }
}
