<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Community\DecorationCatalog;
use App\Services\Community\ForumImageAssets;
use App\Services\Community\MemberCards;
use App\Services\Community\MemberCardsPlugin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberCardController extends Controller
{
    public function builtin(string $asset): BinaryFileResponse
    {
        abort_unless(MemberCardsPlugin::enabled(), 404);

        $isMedal = DecorationCatalog::all()[$asset]['kind'] ?? null;
        abort_unless($isMedal !== null, 404);

        return app(ForumImageAssets::class)->response(DecorationCatalog::path($asset), $isMedal === 'badge' ? 512 : 1024, $isMedal === 'badge' ? 256 : 384);
    }

    public function index(Request $request, MemberCards $cards): View
    {
        $actor = $cards->actor();
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80']]);
        $members = User::query()->when($data['q'] ?? '', fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')))
            ->orderBy('id')->paginate(15, ['id', 'name', 'email', 'status'], 'members_page')->withQueryString();
        $stats = DB::table('forum_member_stats')->whereIn('user_id', $members->modelKeys())->get()->keyBy('user_id');
        $grants = DB::table('forum_member_decorations as m')->join('forum_decorations as d', 'd.id', '=', 'm.decoration_id')
            ->whereIn('m.user_id', $members->modelKeys())->orderBy('m.sort_order')->get(['m.user_id', 'm.decoration_id', 'm.expires_at', 'd.name'])->groupBy('user_id');
        $state = $cards->state();
        $decorations = DB::table('forum_decorations')->orderBy('sort_order')->orderBy('id')->paginate(20, ['*'], 'decorations_page')->withQueryString();
        $choices = DB::table('forum_decorations')->where('is_active', true)->orderBy('sort_order')->limit(200)->get(['id', 'name', 'kind']);

        return view('community.manage', compact('actor', 'members', 'stats', 'grants', 'state', 'decorations', 'choices'));
    }

    public function settings(Request $request, MemberCards $cards): RedirectResponse
    {
        $cards->settings($request->all(), $request->ip());

        return back()->with('success', '狀態條與成長規則已更新。');
    }

    public function decoration(Request $request, MemberCards $cards, ?string $decoration = null): RedirectResponse
    {
        $cards->decoration($decoration === null ? null : $this->id($decoration), $request->all(), $request->ip());

        return back()->with('success', '稱號／勳章已儲存。');
    }

    public function stats(Request $request, MemberCards $cards, string $member): RedirectResponse
    {
        $cards->stats($this->id($member), $request->all(), $request->ip());

        return back()->with('success', '會員數值已更新。');
    }

    public function grant(Request $request, MemberCards $cards, string $member): RedirectResponse
    {
        $cards->grant($this->id($member), $request->all(), $request->ip());

        return back()->with('success', '會員稱號／勳章已更新。');
    }

    public function asset(string $decoration): StreamedResponse
    {
        abort_unless(MemberCardsPlugin::enabled(), 404);
        $row = DB::table('forum_decorations')->where('id', $this->id($decoration))->where('is_active', true)->firstOrFail();
        $path = $row->image_path;
        abort_unless(is_string($path) && preg_match('~^forum-member-cards/[A-Za-z0-9]+\.(png|webp|gif)$~D', $path), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/png', 'image/webp', 'image/gif'], true), 404);

        return $disk->response($path, headers: ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    private function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($id === false, 404);

        return $id;
    }
}
