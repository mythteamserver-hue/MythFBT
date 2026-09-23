<?php

namespace App\Http\Controllers\Marketplace;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketplace\StoreListingDraftRequest;
use App\Models\Category;
use App\Models\Listing;
use App\Services\Marketplace\ListingDraftService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberListingController extends Controller
{
    public function index(Request $request): View
    {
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


    public function create(Request $request): View
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get([
                'id',
                'parent_id',
                'name',
            ]);

        return view(
            'member.listings.create',
            [
                'categories' => $categories,
                'listingTypes' => Listing::TYPES,
                'conditions' => Listing::CONDITIONS,
            ]
        );
    }


    public function store(
        StoreListingDraftRequest $request,
        ListingDraftService $service
    ): RedirectResponse {
        $user = $request->user('web');

        $listing = $service->create(
            $user,
            $request->validated()
        );

        return redirect()
            ->route('member.listings.index')
            ->with(
                'success',
                '商品草稿建立成功。'
            )
            ->with(
                'created_listing_uuid',
                $listing->uuid
            );
    }


    public function show(
        Request $request,
        string $uuid
    ): View {
        $user = $request->user('web');

        $listing = Listing::query()
            ->where('user_id', $user->id)
            ->where('uuid', $uuid)
            ->with([
                'category',
                'images',
            ])
            ->firstOrFail();

        return view(
            'member.listings.show',
            [
                'listing' => $listing,
            ]
        );
    }
}
