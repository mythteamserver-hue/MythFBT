<?php

namespace B2BMarket\ForumCore\Plugins;

interface PluginPage extends ForumPlugin
{
    public function page(array $settings): string;
}
