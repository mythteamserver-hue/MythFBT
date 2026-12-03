<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumPermissionController
{
    public function index(Request $request, ForumAccess $access): View
    {
        $access->requireSuperAdmin();
        $selection = $request->validate(['board_id' => ['nullable', 'integer', 'exists:forum_boards,id'], 'group_id' => ['nullable', 'integer', 'exists:forum_groups,id'], 'admin_id' => ['nullable', 'integer', Rule::exists(config('forum.tables.administrators'), 'id')]]);
        $groups = DB::table('forum_groups')->orderBy('id')->get()->map(function ($group) {
            $group->permissions = json_decode($group->permissions, true);

            return $group;
        });
        $boards = DB::table('forum_boards')->orderBy('name')->get();
        $group = $groups->firstWhere('id', $selection['group_id'] ?? $groups->firstWhere('slug', 'member')?->id);
        $board = $boards->firstWhere('id', $selection['board_id'] ?? $boards->first()?->id);
        $override = $board && $group ? DB::table('forum_board_permissions')->where(['forum_board_id' => $board->id, 'forum_group_id' => $group->id])->first() : null;
        $flags = $override ? json_decode($override->permissions, true) : ($board && $group ? app(ForumPermissions::class)->effective($board->id, ['id' => $group->id, 'permissions' => $group->permissions]) : []);
        $assignments = DB::table('forum_group_members as members')->join('forum_groups as groups', 'members.forum_group_id', '=', 'groups.id')->select('members.user_id', 'groups.name')->orderBy('members.user_id')->paginate(20);
        $adminId = $selection['admin_id'] ?? null;
        $scope = $adminId ? DB::table('forum_moderator_scopes')->where('admin_id', $adminId)->first() : null;
        $moderated = $adminId ? DB::table('forum_board_moderators')->where('admin_id', $adminId)->pluck('forum_board_id')->all() : [];

        return view('forum-core::permissions', compact('groups', 'boards', 'group', 'board', 'override', 'flags', 'assignments', 'adminId', 'scope', 'moderated'));
    }

    public function group(Request $request, ForumAccess $access, ForumPermissions $permissions, ?string $groupId = null): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('forum_groups', 'slug')->ignore($groupId)],
            'is_active' => ['required', 'boolean'], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000'],
            ...$this->flagRules(),
        ]);
        $id = $permissions->saveGroup($groupId === null ? null : (int) $groupId, $data, $actor, $data['reason']);

        return redirect()->route('forum.admin.permissions', ['group_id' => $id])->with('success', '群組權限已更新。');
    }

    public function member(Request $request, ForumAccess $access, ForumPermissions $permissions): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate(['user_id' => ['required', 'integer', 'min:1', Rule::exists(config('forum.tables.members'), 'id')], 'group_id' => ['nullable', 'integer', 'exists:forum_groups,id'], 'reason' => ['required', 'string', 'max:1000']]);
        $permissions->assignMember((int) $data['user_id'], isset($data['group_id']) ? (int) $data['group_id'] : null, $actor, $data['reason']);

        return redirect()->route('forum.admin.permissions')->with('success', '會員群組已更新。');
    }

    public function board(Request $request, ForumAccess $access, ForumPermissions $permissions, string $boardId): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate(['group_id' => ['required', 'integer', 'exists:forum_groups,id'], 'revision' => ['required', 'integer', 'min:0'], 'mode' => ['required', 'in:inherit,override'], 'reason' => ['required', 'string', 'max:1000'], ...$this->flagRules()]);
        $permissions->saveBoard((int) $boardId, (int) $data['group_id'], $data['mode'] === 'inherit' ? null : $data['permissions'], (int) $data['revision'], $actor, $data['reason']);

        return redirect()->route('forum.admin.permissions', ['group_id' => $data['group_id'], 'board_id' => $boardId])->with('success', '版面權限已更新。');
    }

    public function moderator(Request $request, ForumAccess $access, ForumPermissions $permissions): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $data = $request->validate(['admin_id' => ['required', 'integer', 'min:1', Rule::exists(config('forum.tables.administrators'), 'id')], 'all_boards' => ['required', 'boolean'], 'include_descendants' => ['sometimes', 'boolean'], 'board_ids' => ['nullable', 'array'], 'board_ids.*' => ['integer', 'distinct', 'exists:forum_boards,id'], 'reason' => ['required', 'string', 'max:1000']]);
        $permissions->saveModerator((int) $data['admin_id'], (bool) $data['all_boards'], array_map('intval', $data['board_ids'] ?? []), $actor, $data['reason'], (bool) ($data['include_descendants'] ?? false));

        return redirect()->route('forum.admin.permissions', ['admin_id' => $data['admin_id']])->with('success', '版主管理範圍已更新。');
    }

    private function flagRules(): array
    {
        $rules = ['permissions' => ['required', 'array:'.implode(',', array_keys(ForumPermissions::ABILITIES))]];
        foreach (array_keys(ForumPermissions::ABILITIES) as $ability) {
            $rules['permissions.'.$ability] = ['required', 'boolean'];
        }

        return $rules;
    }
}
