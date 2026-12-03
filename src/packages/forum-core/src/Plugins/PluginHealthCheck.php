<?php

namespace B2BMarket\ForumCore\Plugins;

interface PluginHealthCheck extends ForumPlugin
{
    /** @return array{status:string,detail:string} */
    public function health(array $settings): array;
}
