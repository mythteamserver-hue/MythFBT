<?php

namespace B2BMarket\ForumCore\Plugins;

final readonly class PluginManifest
{
    /**
     * @param  list<ForumHook>  $hooks
     * @param  array<string, string>  $requires  Plugin identifiers mapped to version constraints.
     */
    public function __construct(
        public string $id,
        public string $version,
        public string $requiresCore,
        public array $hooks = [],
        public array $requires = [],
    ) {}
}
