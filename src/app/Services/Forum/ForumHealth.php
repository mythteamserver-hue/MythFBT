<?php

namespace App\Services\Forum;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ForumHealth
{
    public function snapshot(): array
    {
        return Cache::store(config('forum-dashboard.snapshot_store'))->remember('forum:health:v1', 45, function (): array {
            $checks = [];
            $start = hrtime(true);
            $checks['database'] = $this->probe(fn () => DB::select('select 1'));
            $latency = round((hrtime(true) - $start) / 1000000, 1);
            $checks['redis'] = $this->probe(function (): bool {
                $cache = Cache::store('redis');
                $key = 'forum:health:'.Str::uuid();
                try {
                    $cache->put($key, 'ok', 10);

                    return $cache->get($key) === 'ok';
                } finally {
                    $cache->forget($key);
                }
            });
            $checks['storage'] = $this->probe(function (): bool {
                $disk = Storage::disk('local');
                $path = 'health/'.Str::uuid();
                try {
                    return $disk->put($path, 'ok') && $disk->get($path) === 'ok';
                } finally {
                    $disk->delete($path);
                }
            });
            $checks['queue'] = ['state' => in_array(config('queue.default'), ['sync', 'null'], true) ? 'na' : 'unknown',
                'detail' => in_array(config('queue.default'), ['sync', 'null'], true) ? '同步執行，不使用背景工作者' : '尚未設定工作者心跳監測'];
            $checks['scheduler'] = ['state' => 'unknown', 'detail' => '尚未設定排程心跳監測'];
            $passed = collect($checks)->where('state', 'pass')->count();
            $failed = collect($checks)->where('state', 'fail')->count();

            return ['checked_at' => now()->toIso8601String(), 'checks' => $checks, 'latency_ms' => $latency,
                'score' => ($passed + $failed) > 0 ? (int) round(100 * $passed / ($passed + $failed)) : null,
                'verified' => $passed + $failed, 'state' => $failed > 0 ? 'degraded' : 'partial'];
        });
    }

    private function probe(callable $probe): array
    {
        try {
            return $probe() === false ? ['state' => 'fail', 'detail' => '檢查未通過'] : ['state' => 'pass', 'detail' => '讀寫檢查通過'];
        } catch (Throwable) {
            return ['state' => 'fail', 'detail' => '檢查失敗，請查閱伺服器設定與日誌'];
        }
    }
}
