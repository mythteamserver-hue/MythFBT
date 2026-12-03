<?php

namespace B2BMarket\ForumCore\Plugins;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use UnexpectedValueException;

final class PluginRegistry
{
    /** @var array<string, ForumPlugin> */
    private array $plugins = [];

    /** @var list<string> */
    private array $unavailable = [];

    public function __construct(Container $container)
    {
        foreach (config('forum.plugins', []) as $class) {
            try {
                $plugin = $container->make($class);
            } catch (\Throwable) {
                $this->unavailable[] = (string) $class;

                continue;
            }
            if (! $plugin instanceof ForumPlugin) {
                throw new LogicException("Invalid forum plugin: {$class}");
            }
            $manifest = $plugin->manifest();
            $parser = new VersionParser;
            $parser->normalize($manifest->version);
            $parser->parseConstraints($manifest->requiresCore);
            if (! $this->validId($manifest->id) || isset($this->plugins[$manifest->id])) {
                throw new LogicException("Invalid or duplicate plugin ID: {$manifest->id}");
            }
            foreach ($manifest->requires as $dependency => $constraint) {
                if (! $this->validId($dependency) || $dependency === $manifest->id) {
                    throw new LogicException("Invalid plugin dependency: {$dependency}");
                }
                $parser->parseConstraints($constraint);
            }
            foreach ($manifest->hooks as $hook) {
                if (! $hook instanceof ForumHook) {
                    throw new UnexpectedValueException('Invalid forum hook.');
                }
            }
            $this->plugins[$manifest->id] = $plugin;
        }
    }

    private function validId(string $id): bool
    {
        return strlen($id) <= 120 && preg_match('/^[a-z0-9][a-z0-9-]*\/[a-z0-9][a-z0-9-]*$/D', $id) === 1;
    }

    public function all(): array
    {
        return $this->plugins;
    }

    public function unavailable(): array
    {
        return $this->unavailable;
    }

    public function installed(): Collection
    {
        return $this->plugins === [] ? collect() : DB::table('forum_plugins')->get()->keyBy('id');
    }

    public function settings(object $state): array
    {
        return json_decode($state->settings, true, flags: JSON_THROW_ON_ERROR);
    }

    public function compatible(ForumPlugin $plugin): bool
    {
        return Semver::satisfies(ForumPlugin::API_VERSION, $plugin->manifest()->requiresCore);
    }

    public function active(string $id, Collection $installed, array $visited = []): bool
    {
        $plugin = $this->plugins[$id] ?? null;
        $state = $installed->get($id);
        if (! $plugin || ! $state || ! $state->enabled || isset($visited[$id]) || ! $this->compatible($plugin)) {
            return false;
        }

        $manifest = $plugin->manifest();
        if ($state->version !== $manifest->version) {
            return false;
        }

        $visited[$id] = true;
        foreach ($manifest->requires as $dependency => $constraint) {
            if (! $this->active($dependency, $installed, $visited)
                || ! Semver::satisfies($installed[$dependency]->version, $constraint)) {
                return false;
            }
        }

        return true;
    }

    public function enabled(string $contract, ?ForumHook $hook = null): iterable
    {
        $installed = $this->installed();
        foreach ($this->plugins as $id => $plugin) {
            if ($plugin instanceof $contract
                && ($hook === null || in_array($hook, $plugin->manifest()->hooks, true))
                && $this->active($id, $installed)) {
                yield $id => [$plugin, $this->settings($installed[$id])];
            }
        }
    }

    public function enabledPlugin(string $id, string $contract): ?array
    {
        $plugin = $this->plugins[$id] ?? null;
        if (! $plugin instanceof $contract) {
            return null;
        }

        $installed = $this->installed();

        return $this->active($id, $installed) ? [$plugin, $this->settings($installed[$id])] : null;
    }
}
