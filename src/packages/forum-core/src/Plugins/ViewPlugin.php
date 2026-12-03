<?php

namespace B2BMarket\ForumCore\Plugins;

/** Trusted, deployed PHP plugins may contribute registered Blade views. */
interface ViewPlugin extends ForumPlugin
{
    public function view(ForumHook $hook): ?string;
}
