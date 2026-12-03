<?php

namespace App\Http\Controllers\Admin;

use App\Services\Community\ForumBanner;
use App\Services\Community\ForumImageAssets;
use App\Services\Community\SecondaryBannerPlugin;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ForumBannerController
{
    public function boardArt(string $asset): BinaryFileResponse
    {
        abort_unless(SecondaryBannerPlugin::enabled(), 404);
        [$file, $width, $height] = match ($asset) {
            'official-announcement' => ['official-announcement.png', 500, 170],
            'board-icons' => ['board-icons.png', 900, 900],
            default => abort(404),
        };

        return app(ForumImageAssets::class)->response(resource_path('community/'.$file), $width, $height);
    }

    public function uploadBanner(Request $request, ForumAccess $access, ForumBanner $banner): JsonResponse
    {
        abort_unless(SecondaryBannerPlugin::enabled(), 404);
        abort_if($access->requireModerator()->role === ForumRole::Moderator, 403);
        abort_unless(app(SecondaryBannerPlugin::class)->canManage(), 403);
        $request->validate(['image' => ['required', 'file']]);
        $id = $banner->store($request->file('image'), $access->requireModerator(), $request->ip());

        return response()->json(['id' => $id, 'url' => route('forum.appearance.banner', ['image' => $id])], 201);
    }

    public function banner(ForumBanner $banner, string $image): StreamedResponse
    {
        return $banner->response($image);
    }
}
