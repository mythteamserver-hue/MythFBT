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

        $isAdmin = (
            $request->is('admin') ||
            $request->is('admin/*')
        );

        if ($isAdmin) {

            config([
                'session.cookie' => 'b2bmarket_admin_session',
                'session.lifetime' => 30,
            ]);

            return;
        }

        config([
            'session.cookie' => 'b2bmarket_session',
            'session.lifetime' => 120,
        ]);
    }
}
