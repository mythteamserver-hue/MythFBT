<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->appendToGroup('web', \App\Http\Middleware\RequireForumInstallation::class);

        $middleware->alias([
            'account.active' => App\Http\Middleware\EnsureAccountIsActive::class,
        ]);

        $middleware->redirectGuestsTo(
            function (Request $request): string {

                if (
                    $request->is('admin') ||
                    $request->is('admin/*')
                ) {
                    return route('admin.login');
                }

                return route('member.login');
            }
        );

        $middleware->redirectUsersTo(
            function (Request $request): string {

                if (
                    $request->is('admin') ||
                    $request->is('admin/*')
                ) {
                    return route('admin.dashboard');
                }

                return route('member.dashboard');
            }
        );

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['install_token']);
    })
    ->create();
