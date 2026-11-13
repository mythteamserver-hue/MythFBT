<?php

namespace B2BMarket\ForumCore\Plugins;

interface ForumPlugin
{
    public const API_VERSION = '0.1.0';

    public function manifest(): PluginManifest;
}
