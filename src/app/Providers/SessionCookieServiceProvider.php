<?php

namespace App\Providers;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class SessionCookieServiceProvider extends ServiceProvider
{
    public function boot(Request $request): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $cookieName = (
            $request->is('admin') ||
            $request->is('admin/*')
        )
            ? 'b2bmarket_admin_session'
            : 'b2bmarket_session';

        config([
            'session.cookie' => $cookieName,
        ]);
    }
}
