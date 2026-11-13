<?php

namespace B2BMarket\ForumCore\Plugins;

interface ConfigurablePlugin extends ForumPlugin
{
    /** @return array<string, array{label: string, rules: array}> */
    public function fields(): array;
}
