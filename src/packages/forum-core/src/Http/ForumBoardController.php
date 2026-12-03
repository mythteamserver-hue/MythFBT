<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumBoard;
use B2BMarket\ForumCore\Models\ForumCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumBoardController
{
    public function index(Request $request, ForumAccess $access, ForumBoardTree $tree): View
    {
        $actor = $access->requireSuperAdmin();
        $selection = $request->validate(['board_id' => ['nullable', 'integer', 'exists:forum_boards,id'], 'category_id' => ['nullable', 'integer', 'exists:forum_categories,id']]);
        $categories = ForumCategory::query()->orderBy('sort_order')->orderBy('id')->get();
        $boards = ForumBoard::query()->orderBy('sort_order')->orderBy('id')->get();
        $ordered = [];
        foreach ($categories as $category) {
            $ordered[$category->id] = $tree->ordered($boards->where('forum_category_id', $category->id));
        }
        $board = isset($selection['board_id']) ? $boards->firstWhere('id', (int) $selection['board_id']) : null;
        $category = isset($selection['category_id']) ? $categories->firstWhere('id', (int) $selection['category_id']) : null;
        $revision = DB::table('forum_settings')->where('key', 'structure')->value('revision') ?? 0;
        $excludedParents = $board ? $tree->descendants($board->id) : [];

        return view('forum-core::boards', compact('actor', 'categories', 'boards', 'ordered', 'board', 'category', 'revision', 'excludedParents'));
    }

    public function category(Request $request, ForumAccess $access, ForumBoardTree $tree, ?string $categoryId = null): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate($this->commonRules() + [
            'slug' => ['required', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('forum_categories', 'slug')->ignore($categoryId)],
        ]);
        $id = $tree->saveCategory($categoryId === null ? null : (int) $categoryId, $data, $actor);

        return redirect()->route('forum.admin.boards', ['category_id' => $id])->with('success', '論壇分類已儲存。');
    }

    public function board(Request $request, ForumAccess $access, ForumBoardTree $tree, ?string $boardId = null): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate($this->commonRules() + [
            'slug' => ['required', 'string', 'max:140', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('forum_boards', 'slug')->ignore($boardId)],
            'forum_category_id' => ['required', 'integer', 'exists:forum_categories,id'],
            'parent_id' => ['nullable', 'integer', 'exists:forum_boards,id'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-zA-Z0-9 _-]*$/D'],
            'is_read_only' => ['required', 'boolean'], 'requires_review' => ['required', 'boolean'],
            'minimum_role' => ['required', Rule::in(['guest', 'member', 'moderator', 'admin', 'super_admin'])],
            'age_requirement' => ['required', Rule::in(['none', 'declared', 'verified'])],
            'independent_permissions' => ['required', 'boolean'], 'show_on_index' => ['required', 'boolean'],
            'index_depth' => ['required', 'integer', 'min:0', 'max:'.ForumBoardTree::MAX_DEPTH],
            'children_layout' => ['required', Rule::in(['list', 'grid'])],
        ]);
        $id = $tree->saveBoard($boardId === null ? null : (int) $boardId, $data, $actor);

        return redirect()->route('forum.admin.boards', ['board_id' => $id])->with('success', '版面及子版面設定已儲存。');
    }

    private function commonRules(): array
    {
        return ['name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:1000000'], 'is_active' => ['required', 'boolean'],
            'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']];
    }
}
