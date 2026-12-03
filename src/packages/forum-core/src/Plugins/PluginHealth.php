<?php

namespace B2BMarket\ForumCore\Plugins;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Throwable;
use UnexpectedValueException;

final readonly class PluginHealth
{
    public function __construct(private PluginRegistry $plugins) {}

    public static function validate(mixed $result): array
    {
        if (! is_array($result) || ! in_array($result['status'] ?? null, ['pass', 'degraded', 'fail', 'unknown'], true)
            || ! is_string($result['detail'] ?? null) || mb_strlen($result['detail']) > 160) {
            throw new UnexpectedValueException('Invalid plugin health response.');
        }

        return ['status' => $result['status'], 'detail' => $result['detail']];
    }

    public function fingerprint(object $state): string
    {
        return hash('sha256', json_encode([$state->version, (bool) $state->enabled, $state->settings, $state->permissions_revision ?? 0, ForumPlugin::API_VERSION], JSON_THROW_ON_ERROR));
    }

    public function snapshot(Collection $states): array
    {
        $rows = $states->isEmpty() ? collect() : DB::table('forum_plugin_health')->whereIn('plugin_id', $states->keys())->get()->keyBy('plugin_id');
        $result = [];
        foreach ($states as $id => $state) {
            $row = $rows->get($id);
            $value = ['status' => 'unknown', 'detail' => '尚未取得有效自檢結果', 'checked_at' => $row?->checked_at];
            if (! $state->enabled) {
                $value['detail'] = '插件已停用';
            } elseif (! $this->plugins->active($id, $states)) {
                $value = array_replace($value, ['status' => 'fail', 'detail' => '版本、依賴或程式未就緒']);
            } elseif (! (($this->plugins->all()[$id] ?? null) instanceof PluginHealthCheck)) {
                $value['detail'] = '此插件尚未提供自檢介面';
            } elseif ($row && hash_equals($this->fingerprint($state), $row->fingerprint) && CarbonImmutable::parse($row->checked_at)->greaterThan(now()->subHours(2))) {
                $value = array_replace($value, ['status' => $row->status, 'detail' => $row->detail]);
            }
            $result[$id] = $value;
        }

        return $result;
    }

    public function collect(?string $only = null): array
    {
        $states = DB::table('forum_plugins')->when($only !== null, fn ($q) => $q->where('id', $only))->get()->keyBy('id');
        abort_if($only !== null && $states->isEmpty(), 404, '找不到已安裝插件。');
        $all = DB::table('forum_plugins')->get()->keyBy('id');
        $checked = 0;
        $failed = 0;
        foreach ($states as $id => $state) {
            $value = ['status' => 'unknown', 'detail' => '插件已停用'];
            if ($state->enabled && ! $this->plugins->active($id, $all)) {
                $value = ['status' => 'fail', 'detail' => '版本、依賴或程式未就緒'];
            } elseif ($state->enabled) {
                $plugin = $this->plugins->all()[$id];
                if (! $plugin instanceof PluginHealthCheck) {
                    $value = ['status' => 'unknown', 'detail' => '此插件尚未提供自檢介面'];
                } else {
                    try {
                        $process = Process::path(base_path())->timeout(8)->run([PHP_BINARY, base_path('artisan'), 'forum:plugin-probe', $id]);
                        if (! $process->successful()) {
                            throw new UnexpectedValueException('Plugin probe failed.');
                        }
                        $value = self::validate(json_decode($process->output(), true, flags: JSON_THROW_ON_ERROR));
                    } catch (Throwable) {
                        $value = ['status' => 'fail', 'detail' => '自檢失敗或逾時，請檢查伺服器日誌'];
                    }
                }
            }
            $stored = DB::transaction(function () use ($id, $state, $value): bool {
                $current = DB::table('forum_plugins')->where('id', $id)->lockForUpdate()->first();
                if (! $current || ! hash_equals($this->fingerprint($state), $this->fingerprint($current))) {
                    return false;
                }
                DB::table('forum_plugin_health')->updateOrInsert(['plugin_id' => $id], $value + ['fingerprint' => $this->fingerprint($current), 'checked_at' => now()]);

                return true;
            });
            $checked += $stored ? 1 : 0;
            $failed += $stored && $value['status'] === 'fail' ? 1 : 0;
        }

        return compact('checked', 'failed');
    }

    public function overview(Collection $states): array
    {
        $health = $this->snapshot($states);
        $result = ['installed' => $states->count(), 'enabled' => $states->where('enabled', true)->count(), 'disabled' => $states->where('enabled', false)->count(), 'abnormal' => 0, 'items' => []];
        foreach ($states as $id => $state) {
            $ready = $this->plugins->active($id, $states);
            $abnormal = $state->enabled && (! $ready || in_array($health[$id]['status'], ['fail', 'degraded'], true));
            $result['abnormal'] += $abnormal ? 1 : 0;
            $result['items'][] = ['id' => $id, 'version' => $state->version,
                'state' => ! $state->enabled ? '停用' : ($ready ? '可載入' : '異常：版本、依賴或程式未就緒'), 'health' => $health[$id]];
        }

        return $result;
    }
}
