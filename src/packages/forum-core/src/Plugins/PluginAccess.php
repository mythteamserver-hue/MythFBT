<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

final readonly class PluginAccess
{
    public function __construct(private PluginRegistry $plugins, private ForumPermissions $permissions, private Request $request) {}

    public function definitions(ForumPlugin $plugin): array
    {
        if (! $plugin instanceof PermissionPlugin) {
            return [];
        }
        $permissions = $plugin->permissions();
        if (count($permissions) > 32) {
            throw new LogicException('A plugin may declare at most 32 permissions.');
        }
        foreach ($permissions as $key => $definition) {
            if (! is_string($key) || preg_match('/^[a-z][a-z0-9.-]{0,79}$/D', $key) !== 1
                || ! is_array($definition) || ! is_string($definition['label'] ?? null) || mb_strlen($definition['label']) > 80
                || ! in_array($definition['audience'] ?? null, ['member', 'admin'], true)) {
                throw new LogicException('Invalid plugin permission declaration.');
            }
        }

        return $permissions;
    }

    public function allows(string $id, string $permission, ?ForumActor $actor): bool
    {
        if ($actor === null) {
            return false;
        }
        $enabled = $this->plugins->enabledPlugin($id, PermissionPlugin::class);
        if ($enabled === null) {
            return false;
        }
        [$plugin] = $enabled;
        $definition = $this->definitions($plugin)[$permission] ?? null;
        if ($definition === null) {
            return false;
        }
        if ($actor->role === ForumRole::Member) {
            if ($definition['audience'] !== 'member') {
                return false;
            }
            $group = $this->permissions->context($actor);

            return $group['active'] && DB::table('forum_plugin_group_permissions')->where(['plugin_id' => $id, 'forum_group_id' => $group['id'], 'permission' => $permission, 'allowed' => true])->exists();
        }
        if ($definition['audience'] !== 'admin') {
            return false;
        }
        if ($actor->role === ForumRole::SuperAdmin) {
            return true;
        }

        return in_array($actor->role, [ForumRole::Moderator, ForumRole::Admin], true)
            && DB::table('forum_plugin_role_permissions')->where(['plugin_id' => $id, 'admin_role' => $actor->role->value, 'permission' => $permission, 'allowed' => true])->exists();
    }

    public function save(string $id, array $data, ForumActor $actor): void
    {
        abort_unless($actor->role === ForumRole::SuperAdmin, 403);
        $plugin = $this->plugins->all()[$id] ?? abort(404);
        $definitions = $this->definitions($plugin);
        abort_unless(in_array($data['audience'], ['member', 'admin'], true), 422);
        foreach ($data['permissions'] as $key => $allowed) {
            abort_unless(($definitions[$key]['audience'] ?? null) === $data['audience'] && is_bool($allowed), 422);
        }
        DB::transaction(function () use ($id, $data, $actor): void {
            $state = DB::table('forum_plugins')->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $state->permissions_revision === (int) $data['revision'], 409, '插件權限已更新，請重新載入。');
            if ($data['audience'] === 'member') {
                $group = DB::table('forum_groups')->where('id', $data['group_id'])->firstOrFail();
                abort_if($group->slug === 'guest', 422);
                $table = 'forum_plugin_group_permissions';
                $subject = ['forum_group_id' => $group->id];
            } else {
                abort_unless(in_array($data['admin_role'], ['moderator', 'admin'], true), 422);
                $table = 'forum_plugin_role_permissions';
                $subject = ['admin_role' => $data['admin_role']];
            }
            DB::table($table)->where('plugin_id', $id)->where($subject)->delete();
            foreach ($data['permissions'] as $key => $allowed) {
                DB::table($table)->insert($subject + ['plugin_id' => $id, 'permission' => $key, 'allowed' => $allowed, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('forum_plugins')->where('id', $id)->increment('permissions_revision');
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'plugin.permissions', 'target_type' => 'plugin', 'target_id' => 0,
                'reason' => $data['reason'], 'metadata' => json_encode(['plugin_id' => $id, 'subject' => $subject, 'permissions' => $data['permissions']]), 'ip' => $this->request->ip(), 'created_at' => now()]);
        });
    }
}
