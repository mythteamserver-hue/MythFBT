<?php

namespace B2BMarket\ForumCore\Plugins;

use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class PluginLifecycle
{
    public function __construct(private PluginRegistry $plugins, private ForumAccess $access) {}

    public function apply(string $id, string $action, array $settings): void
    {
        $admin = $this->access->requireModerator();
        abort_unless($admin->role === ForumRole::SuperAdmin, 403);
        $plugin = $this->plugins->all()[$id] ?? null;
        abort_unless($plugin || in_array($action, ['disable', 'uninstall'], true), 404);
        $manifest = $plugin?->manifest();

        DB::transaction(function () use ($id, $action, $settings, $plugin, $manifest, $admin): void {
            $table = DB::table('forum_plugins');
            $state = (clone $table)->where('id', $id)->lockForUpdate()->first();
            if ($action === 'install') {
                abort_unless($this->plugins->compatible($plugin), 422);
                $created = $table->insertOrIgnore([
                    'id' => $id, 'version' => $manifest->version, 'enabled' => false,
                    'settings' => '{}', 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($created) {
                    $this->log($id, $admin->id, $action, $manifest->version);
                }

                return;
            }
            abort_unless($state, 404);
            if ($action === 'uninstall') {
                abort_if($state->enabled, 422, '請先停用插件。');
                $table->where('id', $id)->delete();
                $this->log($id, $admin->id, $action, $state->version);

                return;
            }

            $updates = match ($action) {
                'upgrade' => $this->upgrade($plugin, $state),
                'enable' => $this->enable($id, $state),
                'disable' => ['enabled' => false],
                'settings' => ['settings' => json_encode($this->validateSettings($plugin, $settings), JSON_THROW_ON_ERROR)],
                default => abort(422),
            };
            $table->where('id', $id)->update($updates + ['updated_at' => now()]);
            $this->log($id, $admin->id, $action, $updates['version'] ?? $state->version);
        });
    }

    private function log(string $id, int $adminId, string $action, string $version): void
    {
        DB::table('forum_plugin_logs')->insert([
            'plugin_id' => $id, 'admin_id' => $adminId, 'action' => $action,
            'version' => $version, 'created_at' => now(),
        ]);
    }

    private function upgrade(ForumPlugin $plugin, object $state): array
    {
        $version = $plugin->manifest()->version;
        abort_unless($this->plugins->compatible($plugin) && version_compare($version, $state->version, '>'), 422);

        return ['version' => $version, 'enabled' => false];
    }

    private function enable(string $id, object $state): array
    {
        $installed = $this->plugins->installed();
        $installed->put($id, (object) array_replace((array) $state, ['enabled' => true]));
        if (! $this->plugins->active($id, $installed)) {
            throw ValidationException::withMessages(['plugin' => '插件版本或依賴不相容，請先完成升級並啟用依賴。']);
        }

        return ['enabled' => true];
    }

    private function validateSettings(ForumPlugin $plugin, array $settings): array
    {
        abort_unless($plugin instanceof ConfigurablePlugin, 422);
        $rules = array_map(fn (array $field) => $field['rules'], $plugin->fields());

        return Validator::make($settings, $rules)->validated();
    }
}
