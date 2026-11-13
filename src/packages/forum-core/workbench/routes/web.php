<?php

use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Plugins\ForumPlugin;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function (ForumIdentity $identity): JsonResponse {
    return response()->json([
        'plugin_api' => ForumPlugin::API_VERSION,
        'fixture_role' => $identity->member()?->role->value,
    ]);
})->name('forum.workbench');
