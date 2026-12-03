<?php

namespace B2BMarket\ForumCore\Plugins;

use Illuminate\Support\HtmlString;

final readonly class PluginViews
{
    public function __construct(private PluginRegistry $plugins) {}

    public function render(ForumHook $hook, array $data = []): HtmlString
    {
        $html = '';
        foreach ($this->views($hook) as $view) {
            $html .= view($view, $data)->render();
        }

        return new HtmlString($html);
    }

    public function views(ForumHook $hook): array
    {
        $views = [];
        foreach ($this->plugins->enabled(ViewPlugin::class, $hook) as [$plugin]) {
            if ($view = $plugin->view($hook)) {
                $views[] = $view;
            }
        }

        return $views;
    }
}
