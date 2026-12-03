<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Services\Shop\ShopService;
use B2BMarket\ForumCore\ForumMarkdown;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicShopController extends Controller
{
    public function index(ShopService $service): View
    {
        return view('shop.index', ['shops' => $service->publicShops()->latest('id')->paginate(20)]);
    }

    public function show(ShopService $service, ForumMarkdown $markdown, string $slug): View
    {
        $shop = $service->publicShops()->where('shop_slug', $slug)->firstOrFail();
        $listings = $service->publicListings($shop->user_id)->with('coverImage')->latest('published_at')->orderByDesc('id')->paginate(20);

        return view('shop.show', ['shop' => $shop, 'listings' => $listings, 'description' => $markdown->render($shop->description ?? '', false)]);
    }

    public function item(ShopService $service, ForumMarkdown $markdown, string $slug, string $listing): View
    {
        $shop = $service->publicShops()->where('shop_slug', $slug)->firstOrFail();
        $item = $service->publicListings($shop->user_id)->with('images')->whereKey($this->id($listing))->firstOrFail();

        return view('shop.item', ['shop' => $shop, 'item' => $item, 'description' => $markdown->render($item->description ?? '', false)]);
    }

    public function image(ShopService $service, string $slug, string $listing, string $image): StreamedResponse
    {
        $shop = $service->publicShops()->where('shop_slug', $slug)->firstOrFail();
        $item = $service->publicListings($shop->user_id)->whereKey($this->id($listing))->firstOrFail();
        $picture = $item->images()->findOrFail($this->id($image));
        abort_unless(str_starts_with($picture->path, 'listings/'.$item->uuid.'/'), 404);
        $disk = Storage::disk('local');
        if (! $disk->exists($picture->path)) {
            $disk = Storage::disk('public');
            abort_unless($disk->exists($picture->path), 404);
        }
        $mime = $disk->mimeType($picture->path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($picture->path, headers: ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
