<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Plugins\PluginHealth;
use B2BMarket\ForumCore\Plugins\PluginLifecycle;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ForumPluginController
{
    public function index(ForumAccess $access, PluginRegistry $plugins, PluginHealth $checks): View
    {
        abort_unless($access->requireModerator()->role === ForumRole::SuperAdmin, 403);

        $installed = DB::table('forum_plugins')->get()->keyBy('id');

        return view('forum-core::plugins', ['plugins' => $plugins, 'installed' => $installed, 'health' => $checks->snapshot($installed)]);
    }

    public function update(Request $request, ForumAccess $access, PluginLifecycle $lifecycle, string $vendor, string $name): RedirectResponse
    {
        abort_unless($access->requireModerator()->role === ForumRole::SuperAdmin, 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(['install', 'upgrade', 'enable', 'disable', 'settings', 'uninstall'])],
            'settings' => ['sometimes', 'array'],
        ]);
        $lifecycle->apply($vendor.'/'.$name, $data['action'], $data['settings'] ?? []);

        return redirect()->route('forum.admin.plugins.index')->with('plugin_status', '插件設定已更新。');
    }
}
