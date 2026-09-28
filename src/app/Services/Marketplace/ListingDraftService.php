<?php

namespace App\Services\Marketplace;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ListingDraftService
{
    public function create(
        User $user,
        array $data
    ): Listing {
        return DB::transaction(
            function () use ($user, $data): Listing {

                $listing = new Listing();

                $listing->user_id = $user->id;

                $this->applyEditableData(
                    $listing,
                    $data
                );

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


    public function update(
        User $user,
        Listing $listing,
        array $data
    ): Listing {
        return DB::transaction(
            function () use (
                $user,
                $listing,
                $data
            ): Listing {

                if (
                    $listing->user_id !==
                    $user->id
                ) {
                    throw (
                        new ModelNotFoundException()
                    )->setModel(
                        Listing::class,
                        [
                            $listing->uuid,
                        ]
                    );
                }

                if (
                    ! in_array(
                        $listing->status,
                        Listing::EDITABLE_STATUSES,
                        true
                    )
                ) {
                    throw ValidationException::withMessages([
                        'listing' =>
                            '此商品目前狀態不可編輯。',
                    ]);
                }

                $this->applyEditableData(
                    $listing,
                    $data
                );

                $listing->save();

                return $listing->fresh();
            }
        );
    }


    private function applyEditableData(
        Listing $listing,
        array $data
    ): void {
        $listingType =
            $data['listing_type'];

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


        $newTitle = trim(
            $data['title']
        );

        $titleChanged =
            $listing->title !== $newTitle;


        $listing->category_id =
            $data['category_id'] ?? null;

        $listing->listing_type =
            $listingType;

        $listing->item_condition =
            $itemCondition;

        $listing->title =
            $newTitle;


        if (
            ! $listing->exists ||
            $titleChanged ||
            blank($listing->slug)
        ) {
            $listing->slug =
                $this->makeSlug(
                    $newTitle
                );
        }


        $listing->description =
            $data['description'] ?? null;

        $listing->price =
            $data['price'];

        $listing->currency =
            $data['currency'] ?? 'TWD';

        $listing->quantity =
            $data['quantity'];

        $listing->is_negotiable =
            (bool) (
                $data['is_negotiable'] ?? false
            );

        $listing->city =
            $data['city'] ?? null;

        $listing->district =
            $data['district'] ?? null;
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
