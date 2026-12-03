<?php

use B2BMarket\ForumCore\Http\ForumAppearanceController;
use B2BMarket\ForumCore\Http\ForumBoardController;
use B2BMarket\ForumCore\Http\ForumEditorController;
use B2BMarket\ForumCore\Http\ForumEngagementController;
use B2BMarket\ForumCore\Http\ForumModerationController;
use B2BMarket\ForumCore\Http\ForumPermissionController;
use B2BMarket\ForumCore\Http\ForumPluginController;
use B2BMarket\ForumCore\Http\ForumPluginPageController;
use B2BMarket\ForumCore\Http\ForumPluginPermissionController;
use B2BMarket\ForumCore\Http\ForumPostingController;
use B2BMarket\ForumCore\Http\ForumReportController;
use B2BMarket\ForumCore\Http\ForumReviewController;
use B2BMarket\ForumCore\Http\ForumSearchController;
use B2BMarket\ForumCore\Http\OfficialPublishingController;
use B2BMarket\ForumCore\Http\PrivateForumResponse;
use B2BMarket\ForumCore\Http\PublicationsController;
use B2BMarket\ForumCore\Http\PublicForumController;
use Illuminate\Support\Facades\Route;

Route::get('/forum-assets/editor/{asset}', [ForumEditorController::class, 'asset'])->name('forum.editor.asset');

Route::middleware([...config('forum.public_middleware'), PrivateForumResponse::class])->prefix('forum')->name('forum.')->group(function (): void {
    Route::get('/', [PublicForumController::class, 'index'])->name('index');
    Route::get('/{boardSlug}', [PublicForumController::class, 'board'])->name('board');
    Route::get('/{boardSlug}/{threadId}-{slug}', [PublicForumController::class, 'thread'])
        ->whereNumber('threadId')->name('thread');
});

Route::get('/search', ForumSearchController::class)
    ->middleware(config('forum.public_middleware'))->name('forum.search');

Route::get('/forum-plugins/{vendor}/{name}', ForumPluginPageController::class)
    ->middleware([...config('forum.public_middleware'), PrivateForumResponse::class])->name('forum.plugins.page');

Route::middleware(config('forum.public_middleware'))->group(function (): void {
    Route::get('/announcements', [PublicationsController::class, 'announcements'])->name('announcements');
    Route::get('/updates', [PublicationsController::class, 'updates'])->name('updates');
});

if (config('forum.write_routes')) {
    Route::middleware([...config('forum.admin_middleware'), PrivateForumResponse::class])->prefix('admin/plugins')->name('forum.admin.plugins.')->group(function (): void {
        Route::get('/{vendor}/{name}/permissions', [ForumPluginPermissionController::class, 'index'])->name('permissions');
        Route::post('/{vendor}/{name}/permissions', [ForumPluginPermissionController::class, 'update'])->name('permissions.update');
        Route::get('/', [ForumPluginController::class, 'index'])->name('index');
        Route::post('/{vendor}/{name}', [ForumPluginController::class, 'update'])->name('update');
    });
    Route::middleware([...config('forum.member_middleware'), PrivateForumResponse::class])->prefix('member/forum')->name('forum.member.')->group(function (): void {
        Route::get('/submissions', [ForumReviewController::class, 'submissions'])->name('submissions');
        Route::patch('/submissions/{reviewId}', [ForumReviewController::class, 'update'])->whereNumber('reviewId')->middleware('throttle:20,10')->name('submissions.update');
        Route::delete('/submissions/{reviewId}', [ForumReviewController::class, 'withdraw'])->whereNumber('reviewId')->name('submissions.withdraw');
        Route::post('/submissions/{reviewId}/preview', [ForumReviewController::class, 'preview'])->whereNumber('reviewId')->middleware('throttle:60,1')->name('submissions.preview');
        Route::post('/editor/{boardSlug}/preview', [ForumEditorController::class, 'memberPreview'])->name('preview');
        Route::get('/subscriptions', [ForumEngagementController::class, 'subscriptions'])->name('subscriptions');
        Route::post('/engagement/{threadId}/subscription', [ForumEngagementController::class, 'subscription'])->name('subscription');
        Route::post('/engagement/{threadId}/reaction/{postId?}', [ForumEngagementController::class, 'reaction'])->name('reaction');
        Route::post('/engagement/{threadId}/report/{postId?}', [ForumEngagementController::class, 'report'])->name('report');
        Route::post('/age-declaration', [ForumPostingController::class, 'declareAdult'])->name('age');
        Route::post('/{boardSlug}/threads', [ForumPostingController::class, 'create'])->name('create');
        Route::post('/{boardSlug}/threads/{threadId}/posts', [ForumPostingController::class, 'reply'])->name('reply');
        Route::patch('/{boardSlug}/threads/{threadId}/posts/{postId}', [ForumPostingController::class, 'update'])->name('update');
        Route::delete('/{boardSlug}/threads/{threadId}/posts/{postId}', [ForumPostingController::class, 'delete'])->name('delete');
    });

    Route::middleware([...config('forum.admin_middleware'), PrivateForumResponse::class])->prefix('admin/forum')->name('forum.admin.')->group(function (): void {
        Route::get('/boards', [ForumBoardController::class, 'index'])->name('boards');
        Route::post('/boards', [ForumBoardController::class, 'board'])->name('boards.store');
        Route::patch('/boards/{boardId}/structure', [ForumBoardController::class, 'board'])->whereNumber('boardId')->name('boards.update');
        Route::post('/categories', [ForumBoardController::class, 'category'])->name('categories.store');
        Route::patch('/categories/{categoryId}', [ForumBoardController::class, 'category'])->whereNumber('categoryId')->name('categories.update');
        Route::get('/reviews', [ForumReviewController::class, 'index'])->name('reviews');
        Route::patch('/reviews/{reviewId}', [ForumReviewController::class, 'resolve'])->whereNumber('reviewId')->name('reviews.resolve');
        Route::patch('/review-boards/{boardId}', [ForumReviewController::class, 'board'])->whereNumber('boardId')->name('reviews.board');
        Route::get('/permissions', [ForumPermissionController::class, 'index'])->name('permissions');
        Route::post('/permissions/groups', [ForumPermissionController::class, 'group'])->name('permissions.group.store');
        Route::patch('/permissions/groups/{groupId}', [ForumPermissionController::class, 'group'])->whereNumber('groupId')->name('permissions.group.update');
        Route::post('/permissions/members', [ForumPermissionController::class, 'member'])->name('permissions.member');
        Route::post('/permissions/boards/{boardId}', [ForumPermissionController::class, 'board'])->whereNumber('boardId')->name('permissions.board');
        Route::post('/permissions/moderators', [ForumPermissionController::class, 'moderator'])->name('permissions.moderator');
        Route::post('/editor/preview', [ForumEditorController::class, 'officialPreview'])->name('editor.preview');
        Route::get('/appearance', [ForumAppearanceController::class, 'edit'])->name('appearance');
        Route::post('/appearance/preview', [ForumAppearanceController::class, 'preview'])->name('appearance.preview');
        Route::post('/appearance', [ForumAppearanceController::class, 'update'])->name('appearance.update');
        Route::get('/reports', [ForumReportController::class, 'index'])->name('reports');
        Route::patch('/reports/{reportId}', [ForumReportController::class, 'update'])->name('reports.update');
        Route::get('/publish', [OfficialPublishingController::class, 'create'])->name('publish');
        Route::post('/publish', [OfficialPublishingController::class, 'store'])->name('publish.store');
        Route::get('/', [ForumModerationController::class, 'index'])->name('index');
        Route::get('/threads/{threadId}', [ForumModerationController::class, 'show'])->name('show');
        Route::patch('/threads/{threadId}', [ForumModerationController::class, 'thread'])->name('thread');
        Route::patch('/threads/{threadId}/posts/{postId}', [ForumModerationController::class, 'post'])->name('post');
        Route::patch('/boards/{boardId}', [ForumModerationController::class, 'board'])->name('board');
    });
}
