<?php

use B2BMarket\ForumCore\ForumCoreServiceProvider;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;

require_once dirname(__DIR__, 4).'/vendor/autoload.php';
require_once __DIR__.'/FixtureForumIdentity.php';
require_once __DIR__.'/MockAdultVerification.php';
require_once __DIR__.'/../database/seeders/ForumDemoSeeder.php';

$app = Application::configure(basePath: dirname(__DIR__))
    ->withProviders([ForumCoreServiceProvider::class], withBootstrapProviders: false)
    ->withRouting(using: function (): void {
        Route::group([], __DIR__.'/../routes/web.php');
    })
    ->withExceptions()
    ->withMiddleware()
    ->create();

$app->scoped(ForumIdentity::class, FixtureForumIdentity::class);
$app->useStoragePath(dirname(__DIR__).'/storage');

return $app;
