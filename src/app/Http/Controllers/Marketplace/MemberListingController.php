<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\StoreListingDraftRequest;
use App\Http\Requests\Marketplace\UpdateListingDraftRequest;
use App\Models\Category;
use App\Models\Listing;
use App\Services\Marketplace\ListingDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberListingController extends Controller
{
    public function index(
        Request $request
    ): View {
        $user = $request->user('web');

        $listings = Listing::query()
            ->where('user_id', $user->id)
            ->with('coverImage')
            ->latest('id')
            ->paginate(20);

        return view(
            'member.listings.index',
            [
                'listings' => $listings,
            ]
        );
    }


    public function create(
        Request $request
    ): View {
        return view(
            'member.listings.create',
            [
                'categories' =>
                    $this->activeCategories(),

                'listingTypes' =>
                    Listing::TYPES,

                'conditions' =>
                    Listing::CONDITIONS,
            ]
        );
    }


    public function store(
        StoreListingDraftRequest $request,
        ListingDraftService $service
    ): RedirectResponse {
        $listing = $service->create(
            $request->user('web'),
            $request->validated()
        );

        return redirect()
            ->route(
                'member.listings.show',
                [
                    'uuid' =>
                        $listing->uuid,
                ]
            )
            ->with(
                'success',
                '商品草稿建立成功。'
            );
    }


    public function show(
        Request $request,
        string $uuid
    ): View {
        $listing = $this->ownedListing(
            $request,
            $uuid
        );

        $listing->load([
            'category',
            'images',
        ]);

        return view(
            'member.listings.show',
            [
                'listing' => $listing,
            ]
        );
    }


    public function edit(
        Request $request,
        string $uuid
    ): View {
        $listing = $this->ownedListing(
            $request,
            $uuid
        );

        abort_unless(
            in_array(
                $listing->status,
                Listing::EDITABLE_STATUSES,
                true
            ),
            403,
            '此商品目前狀態不可編輯。'
        );

        return view(
            'member.listings.edit',
            [
                'listing' =>
                    $listing,

                'categories' =>
                    $this->activeCategories(),

                'listingTypes' =>
                    Listing::TYPES,

                'conditions' =>
                    Listing::CONDITIONS,
            ]
        );
    }


    public function update(
        UpdateListingDraftRequest $request,
        ListingDraftService $service,
        string $uuid
    ): RedirectResponse {
        $listing = $this->ownedListing(
            $request,
            $uuid
        );

        $listing = $service->update(
            $request->user('web'),
            $listing,
            $request->validated()
        );

        return redirect()
            ->route(
                'member.listings.show',
                [
                    'uuid' =>
                        $listing->uuid,
                ]
            )
            ->with(
                'success',
                '商品資料更新成功。'
            );
    }


    private function ownedListing(
        Request $request,
        string $uuid
    ): Listing {
        return Listing::query()
            ->where(
                'user_id',
                $request->user('web')->id
            )
            ->where(
                'uuid',
                $uuid
            )
            ->firstOrFail();
    }


    private function activeCategories()
    {
        return Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get([
                'id',
                'parent_id',
                'name',
            ]);
    }
}
