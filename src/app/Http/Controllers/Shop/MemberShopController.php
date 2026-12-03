<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\SellerProfile;
use App\Services\Shop\ShopService;
use B2BMarket\ForumCore\ForumMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MemberShopController extends Controller
{
    public function manage(Request $request, ShopService $service): View|RedirectResponse
    {
        $actor = $service->actor();
        if ($request->isMethod('POST')) {
            $service->save($request->all());

            return redirect()->route('forum.extensions.b2bmarket.shop.member.manage')->with('success', '店鋪資料已送出審核，通過後才會公開。');
        }

        return view('shop.manage', ['shop' => SellerProfile::where('user_id', $actor->id)->first()]);
    }

    public function preview(Request $request, ShopService $service, ForumMarkdown $markdown): JsonResponse
    {
        $actor = $service->actor();
        $service->limit('preview:'.$actor->id, 60, 60);
        $data = $request->validate(['content' => ['nullable', 'string', 'max:20000']]);
        $content = $data['content'] ?? '';

        return response()->json(['html' => $markdown->render($content, false), 'length' => mb_strlen($content), 'limit' => 20000]);
    }
}
