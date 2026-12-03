<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Console\CollectPluginHealth;
use B2BMarket\ForumCore\Console\ProbePluginHealth;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Plugins\PluginRoutes;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ForumCoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/forum.php', 'forum');
        $this->app->scoped(ForumAppearance::class);

        $this->app->scopedIf(ForumIdentity::class, function (): ForumIdentity {
            throw new \LogicException('The host must bind the forum identity adapter.');
        });
    }

    public function boot(): void
    {
        $this->commands([CollectPluginHealth::class, ProbePluginHealth::class]);
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'forum-core');
        View::composer(['forum-core::layout', 'forum-core::index'], function ($view): void {
            $view->with('forumAppearance', $view->getData()['forumAppearance'] ?? app(ForumAppearance::class)->current());
        });

        if (config('forum.public_routes')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            if (! $this->app->routesAreCached()) {
                app(PluginRoutes::class)->register();
            }
        }
    }
}
