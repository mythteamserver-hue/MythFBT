<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumAppearance;
use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Models\ForumCategory;
use B2BMarket\ForumCore\Plugins\AppearancePlugin;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumAppearanceController
{
    public function edit(ForumAccess $access, ForumAppearance $appearance): View
    {
        $this->authorize($access);

        return view('forum-core::appearance', ['state' => $appearance->state(), 'defaults' => ForumAppearance::defaults()]);
    }

    public function preview(Request $request, ForumAccess $access): View
    {
        $this->authorize($access);
        $settings = $this->settings($request);
        $tree = app(ForumBoardTree::class);
        $ids = $tree->indexIds(app(ForumPermissions::class)->readableIds(null, ['none']));
        $categories = ForumCategory::query()->where('is_active', true)
            ->whereHas('boards', fn ($boards) => $boards->publiclyVisible()->whereIn('id', $ids))
            ->with(['boards' => fn ($boards) => $boards->publiclyVisible()->whereIn('id', $ids)
                ->withCount(['threads as visible_threads_count' => fn ($threads) => $threads->publishedContent()])
                ->withMax(['threads as latest_visible_at' => fn ($threads) => $threads->publishedContent()], 'published_at')
                ->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')->orderBy('id')->paginate(20);

        return view('forum-core::index', [
            'categories' => $categories, 'tree' => $tree, 'access' => $access, 'forumAppearance' => $settings, 'appearancePreview' => true,
        ]);
    }

    public function update(Request $request, ForumAccess $access, ForumAppearance $appearance): RedirectResponse
    {
        $this->authorize($access);
        $settings = $this->settings($request);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'action' => ['required', Rule::in(['draft', 'publish'])]]);
        $appearance->save($settings, (int) $data['revision'], $data['action'] === 'publish', $access->requireModerator(), $request->ip());

        return redirect()->route('forum.admin.appearance')->with('success', $data['action'] === 'publish' ? '前台風格已發布。' : '草稿已儲存，公開前台尚未變更。');
    }

    private function authorize(ForumAccess $access): void
    {
        abort_if($access->requireModerator()->role === ForumRole::Moderator, 403);
    }

    private function settings(Request $request): array
    {
        $text = ['nullable', 'string', 'regex:/^[^<>\p{C}]*$/u'];
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:80', 'regex:/^[^<>\p{C}]*$/u'],
            'tagline' => [...$text, 'max:100'], 'welcome_text' => [...$text, 'max:300'],
            'primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'nav_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'page_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'content_width' => ['required', 'integer', Rule::in([960, 1120, 1280])],
            'density' => ['required', Rule::in(['compact', 'comfortable'])],
            'board_columns' => ['sometimes', 'integer', Rule::in([2, 3, 4, 5])],
        ]);
        validator($data, [
            'primary_color' => [function (string $attribute, mixed $value, \Closure $fail): void {
                if (ForumAppearance::contrastRatio($value, '#ffffff') < 4.5) {
                    $fail('主色請選擇較深的顏色，以確保連結與文字清楚可讀。');
                }
            }],
            'page_color' => [function (string $attribute, mixed $value, \Closure $fail): void {
                if (ForumAppearance::contrastRatio($value, '#182e46') < 4.5) {
                    $fail('頁面背景請選擇較淺的顏色，以確保文字清楚可讀。');
                }
            }],
        ])->validate();
        $data['tagline'] ??= '';
        $data['welcome_text'] ??= '';
        $data['content_width'] = (int) $data['content_width'];
        $data['board_columns'] = (int) ($data['board_columns'] ?? app(ForumAppearance::class)->state()['draft']['board_columns']);
        foreach (app(PluginRegistry::class)->enabled(AppearancePlugin::class) as [$plugin]) {
            $data += $plugin->validateAppearance($request);
        }

        return $data;
    }
}
