<?php

use B2BMarket\ForumCore\Http\ForumModerationController;
use B2BMarket\ForumCore\Http\ForumPluginController;
use B2BMarket\ForumCore\Http\ForumPluginPageController;
use B2BMarket\ForumCore\Http\ForumPostingController;
use B2BMarket\ForumCore\Http\OfficialPublishingController;
use B2BMarket\ForumCore\Http\PrivateForumResponse;
use B2BMarket\ForumCore\Http\PublicationsController;
use B2BMarket\ForumCore\Http\PublicForumController;
use Illuminate\Support\Facades\Route;

Route::middleware([...config('forum.public_middleware'), PrivateForumResponse::class])->prefix('forum')->name('forum.')->group(function (): void {
    Route::get('/', [PublicForumController::class, 'index'])->name('index');
    Route::get('/{boardSlug}', [PublicForumController::class, 'board'])->name('board');
    Route::get('/{boardSlug}/{threadId}-{slug}', [PublicForumController::class, 'thread'])
        ->whereNumber('threadId')->name('thread');
});

Route::get('/forum-plugins/{vendor}/{name}', ForumPluginPageController::class)
    ->middleware([...config('forum.public_middleware'), PrivateForumResponse::class])->name('forum.plugins.page');

Route::middleware(config('forum.public_middleware'))->group(function (): void {
    Route::get('/announcements', [PublicationsController::class, 'announcements'])->name('announcements');
    Route::get('/updates', [PublicationsController::class, 'updates'])->name('updates');
});

if (config('forum.write_routes')) {
    Route::middleware([...config('forum.admin_middleware'), PrivateForumResponse::class])->prefix('admin/plugins')->name('forum.admin.plugins.')->group(function (): void {
        Route::get('/', [ForumPluginController::class, 'index'])->name('index');
        Route::post('/{vendor}/{name}', [ForumPluginController::class, 'update'])->name('update');
    });
    Route::middleware([...config('forum.member_middleware'), PrivateForumResponse::class])->prefix('member/forum')->name('forum.member.')->group(function (): void {
        Route::post('/age-declaration', [ForumPostingController::class, 'declareAdult'])->name('age');
        Route::post('/{boardSlug}/threads', [ForumPostingController::class, 'create'])->name('create');
        Route::post('/{boardSlug}/threads/{threadId}/posts', [ForumPostingController::class, 'reply'])->name('reply');
        Route::patch('/{boardSlug}/threads/{threadId}/posts/{postId}', [ForumPostingController::class, 'update'])->name('update');
        Route::delete('/{boardSlug}/threads/{threadId}/posts/{postId}', [ForumPostingController::class, 'delete'])->name('delete');
    });

    Route::middleware([...config('forum.admin_middleware'), PrivateForumResponse::class])->prefix('admin/forum')->name('forum.admin.')->group(function (): void {
        Route::get('/publish', [OfficialPublishingController::class, 'create'])->name('publish');
        Route::post('/publish', [OfficialPublishingController::class, 'store'])->name('publish.store');
        Route::get('/', [ForumModerationController::class, 'index'])->name('index');
        Route::get('/threads/{threadId}', [ForumModerationController::class, 'show'])->name('show');
        Route::patch('/threads/{threadId}', [ForumModerationController::class, 'thread'])->name('thread');
        Route::patch('/threads/{threadId}/posts/{postId}', [ForumModerationController::class, 'post'])->name('post');
        Route::patch('/boards/{boardId}', [ForumModerationController::class, 'board'])->name('board');
    });
}
