<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Throwable;

final readonly class PluginSurfaces
{
    public function __construct(private PluginRegistry $plugins, private PluginRoutes $routes, private PluginAccess $permissions, private ForumAccess $access, private ForumIdentity $identity) {}

    public function items(ForumHook $hook, ?int $profileUserId = null): array
    {
        $audience = match ($hook) {
            ForumHook::MemberNavigation, ForumHook::MemberDashboard => 'member',
            ForumHook::AdminNavigation, ForumHook::AdminDashboard => 'admin',
            default => 'public',
        };
        $member = $this->access->member();
        $administrator = $this->identity->administrator();
        if (($audience === 'member' && $member === null) || ($audience === 'admin' && $administrator === null)) {
            return [];
        }
        $context = new PluginContext($hook, $member, $administrator, $profileUserId);
        $items = [];
        foreach ($this->plugins->enabled(SurfacePlugin::class, $hook) as $id => [$plugin, $settings]) {
            try {
                $definitions = $this->routes->definitions($plugin);
                foreach (array_slice($plugin->surfaces($context, $settings), 0, 20) as $item) {
                    if (! is_array($item) || ! is_string($item['label'] ?? null) || trim($item['label']) === '' || mb_strlen($item['label']) > 120
                        || ! is_string($item['route'] ?? null) || ! is_array($item['parameters'] ?? []) || ! is_string($item['text'] ?? '') || mb_strlen($item['text'] ?? '') > 2000) {
                        continue;
                    }
                    $definition = $definitions[$item['route']] ?? null;
                    if ($definition === null || $definition['audience'] !== $audience) {
                        continue;
                    }
                    $actor = $audience === 'admin' ? $administrator : $member;
                    if ($audience !== 'public' && ! $this->permissions->allows($id, $definition['permission'], $actor)) {
                        continue;
                    }
                    $routeName = PluginRoutes::name($id, $audience, $definition['name']);
                    if (! Route::has($routeName)) {
                        continue;
                    }
                    $items[] = ['label' => $item['label'], 'text' => $item['text'] ?? '', 'url' => route($routeName, $item['parameters'] ?? [])];
                }
            } catch (Throwable) {
                Log::warning('Plugin surface could not be rendered.', ['plugin_id' => $id, 'hook' => $hook->value]);
            }
        }

        return $items;
    }
}
