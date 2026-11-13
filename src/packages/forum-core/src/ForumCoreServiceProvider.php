<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Identity\ForumIdentity;
use Illuminate\Support\ServiceProvider;

class ForumCoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/forum.php', 'forum');

        $this->app->scopedIf(ForumIdentity::class, function (): ForumIdentity {
            throw new \LogicException('The host must bind the forum identity adapter.');
        });
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'forum-core');

        if (config('forum.public_routes')) {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        }
    }
}
