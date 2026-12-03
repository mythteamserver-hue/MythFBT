<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Plugins\PluginAccess;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumPluginPermissionController
{
    public function index(Request $request, ForumAccess $access, PluginRegistry $plugins, PluginAccess $permissions, string $vendor, string $name): View
    {
        $actor = $access->requireSuperAdmin();
        $id = $vendor.'/'.$name;
        $plugin = $plugins->all()[$id] ?? abort(404);
        $definitions = $permissions->definitions($plugin);
        abort_if($definitions === [], 404);
        $state = DB::table('forum_plugins')->where('id', $id)->firstOrFail();
        $selection = $request->validate(['audience' => ['nullable', Rule::in(['member', 'admin'])], 'group_id' => ['nullable', 'integer', 'exists:forum_groups,id'], 'admin_role' => ['nullable', Rule::in(['moderator', 'admin'])]]);
        $audience = $selection['audience'] ?? (collect($definitions)->contains('audience', 'member') ? 'member' : 'admin');
        $groups = DB::table('forum_groups')->where('slug', '<>', 'guest')->orderBy('id')->get();
        $group = isset($selection['group_id']) ? $groups->firstWhere('id', (int) $selection['group_id']) : $groups->firstWhere('slug', 'member');
        $adminRole = $selection['admin_role'] ?? 'admin';
        $grants = $audience === 'member'
            ? DB::table('forum_plugin_group_permissions')->where(['plugin_id' => $id, 'forum_group_id' => $group?->id])->pluck('allowed', 'permission')
            : DB::table('forum_plugin_role_permissions')->where(['plugin_id' => $id, 'admin_role' => $adminRole])->pluck('allowed', 'permission');
        $definitions = array_filter($definitions, fn ($definition) => $definition['audience'] === $audience);

        return view('forum-core::plugin-permissions', compact('actor', 'id', 'state', 'definitions', 'audience', 'groups', 'group', 'adminRole', 'grants'));
    }

    public function update(Request $request, ForumAccess $access, PluginRegistry $plugins, PluginAccess $permissions, string $vendor, string $name): RedirectResponse
    {
        $actor = $access->requireSuperAdmin();
        $id = $vendor.'/'.$name;
        $plugin = $plugins->all()[$id] ?? abort(404);
        $base = $request->validate(['audience' => ['required', Rule::in(['member', 'admin'])], 'group_id' => ['required_if:audience,member', 'nullable', 'integer', 'exists:forum_groups,id'],
            'admin_role' => ['required_if:audience,admin', 'nullable', Rule::in(['moderator', 'admin'])], 'revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:1000']]);
        $definitions = array_filter($permissions->definitions($plugin), fn ($definition) => $definition['audience'] === $base['audience']);
        abort_if($definitions === [], 422);
        $rules = ['permissions' => ['required', 'array:'.implode(',', array_keys($definitions))]];
        foreach ($definitions as $key => $definition) {
            $rules['permissions.'.str_replace('.', '\\.', $key)] = ['required', 'boolean'];
        }
        $flags = $request->validate($rules)['permissions'];
        $permissions->save($id, $base + ['permissions' => array_map(fn ($allowed) => (bool) $allowed, $flags)], $actor);

        return redirect()->route('forum.admin.plugins.permissions', ['vendor' => $vendor, 'name' => $name, 'audience' => $base['audience'], 'group_id' => $base['group_id'] ?? null, 'admin_role' => $base['admin_role'] ?? null])->with('success', '插件權限已更新。');
    }
}
