<?php

namespace B2BMarket\ForumCore\Plugins;

interface AdminNavigationPlugin extends PluginPage
{
    public function navigationLabel(array $settings): ?string;
}
