<?php

namespace App\Services\Forum;

use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Plugins\ForumPlugin;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class ForumVersion
{
    public function source(): array
    {
        $row = DB::table('forum_settings')->where('key', 'release-source')->first();

        return $row ? json_decode($row->value, true, flags: JSON_THROW_ON_ERROR) : ['owner' => '', 'repository' => ''];
    }

    public function configure(array $source, ForumActor $actor, ?string $ip): void
    {
        abort_unless($actor->role === ForumRole::SuperAdmin, 403);
        DB::transaction(function () use ($source, $actor, $ip): void {
            DB::table('forum_settings')->updateOrInsert(['key' => 'release-source'], ['value' => json_encode($source),
                'updated_by' => $actor->id, 'updated_at' => now()]);
            DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'release.source',
                'target_type' => 'settings', 'target_id' => 0, 'metadata' => json_encode($source), 'ip' => $ip, 'created_at' => now()]);
        });
    }

    public function installed(): array
    {
        $path = resource_path('forum-build.json');
        $build = is_file($path) ? json_decode(file_get_contents($path), true) : [];

        return array_replace(['version' => null, 'commit' => null, 'built_at' => null, 'dirty' => null, 'plugin_api' => ForumPlugin::API_VERSION], is_array($build) ? $build : []);
    }

    public function state(): array
    {
        $source = $this->source();

        return Cache::store(config('forum-dashboard.snapshot_store'))->get($this->key($source), ['status' => $source['owner'] ? 'unchecked' : 'disabled', 'latest' => null, 'checked_at' => null, 'success_at' => null, 'url' => null]);
    }

    public function refresh(bool $force = false): array
    {
        $source = $this->source();
        if (! $source['owner'] || ! $source['repository']) {
            return $this->state();
        }
        $cache = Cache::store(config('forum-dashboard.snapshot_store'));
        $key = $this->key($source);
        $state = $this->state();
        if (! $force && $state['checked_at'] && now()->diffInSeconds(CarbonImmutable::parse($state['checked_at']), true) < 21600) {
            return $state;
        }
        $state['checked_at'] = now()->toIso8601String();
        try {
            $request = Http::acceptJson()->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2026-03-10', 'User-Agent' => 'B2BMarket-Forum'])
                ->connectTimeout(2)->timeout(5)->withoutRedirecting();
            if ($token = config('forum-dashboard.github_token')) {
                $request = $request->withToken($token);
            }
            $response = $request->get('https://api.github.com/repos/'.$source['owner'].'/'.$source['repository'].'/releases/latest')->throw();
            $tag = $response->json('tag_name');
            if (! is_string($tag) || ! preg_match('/^(?:forum-standalone-)?v?(\d+\.\d+\.\d+)$/D', $tag, $matches)
                || $response->json('draft') !== false || $response->json('prerelease') !== false) {
                throw new \UnexpectedValueException('Release is not a stable semantic version.');
            }
            $state = array_replace($state, ['status' => 'ok', 'latest' => $matches[1], 'success_at' => now()->toIso8601String(),
                'url' => 'https://github.com/'.$source['owner'].'/'.$source['repository'].'/releases/tag/'.rawurlencode($tag)]);
        } catch (Throwable) {
            $state['status'] = 'error';
        }
        $cache->put($key, $state, 2592000);

        return $state;
    }

    private function key(array $source): string
    {
        return 'forum:release:'.hash('sha256', $source['owner'].'/'.$source['repository']);
    }
}
