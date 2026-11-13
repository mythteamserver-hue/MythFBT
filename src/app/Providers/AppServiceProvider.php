<?php

namespace App\Providers;

use App\Services\Forum\B2BMarketForumIdentity;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ForumIdentity::class, B2BMarketForumIdentity::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
