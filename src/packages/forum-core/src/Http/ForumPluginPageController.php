<?php

namespace B2BMarket\ForumCore\Http;

use B2BMarket\ForumCore\Plugins\PluginPage;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\View\View;

class ForumPluginPageController
{
    public function __invoke(PluginRegistry $plugins, string $vendor, string $name): View
    {
        [$plugin, $settings] = $plugins->enabledPlugin($vendor.'/'.$name, PluginPage::class) ?? abort(404);

        return view('forum-core::plugin-page', ['text' => $plugin->page($settings)]);
    }
}
