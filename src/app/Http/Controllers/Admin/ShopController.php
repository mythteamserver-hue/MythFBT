<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SellerProfile;
use App\Services\Shop\ShopService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShopController extends Controller
{
    public function index(Request $request, ShopService $service): View
    {
        $actor = $service->actor(true);
        $data = $request->validate(['status' => ['nullable', Rule::in(['pending', 'approved', 'rejected', 'suspended', 'all'])]]);
        $status = $data['status'] ?? 'pending';
        $shops = SellerProfile::query()->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->with('user:id,name,email,status')->orderByDesc('id')->paginate(20)->withQueryString();

        return view('shop.review', compact('actor', 'shops', 'status'));
    }

    public function decide(Request $request, ShopService $service, string $shop): RedirectResponse
    {
        $id = filter_var($shop, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);
        $service->review(SellerProfile::findOrFail($id), $request->all(), $request->ip());

        return redirect()->route('forum.extensions.b2bmarket.shop.admin.review')->with('success', '店鋪審核結果已儲存。');
    }
}
