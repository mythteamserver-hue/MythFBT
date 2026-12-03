<?php

use App\Http\Controllers\AccountProfileController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ForumBannerController;
use App\Http\Controllers\Admin\MemberCardController;
use App\Http\Controllers\Auth\MemberAuthController;
use App\Http\Controllers\ForumInstallController;
use App\Http\Controllers\ForumNotificationsController;
use App\Http\Controllers\Marketplace\MemberListingController;
use App\Http\Controllers\Marketplace\MemberListingImageController;
use App\Http\Controllers\PortalController;
use B2BMarket\ForumCore\Http\PrivateForumResponse;
use Illuminate\Support\Facades\Route;

Route::get('/forum/member-card-builtin/{asset}', [MemberCardController::class, 'builtin'])->name('forum.member-card.builtin');
Route::get('/forum/member-card-assets/{decoration}', [MemberCardController::class, 'asset'])->name('forum.member-card.asset');
Route::get('/forum/appearance/banner/{image}', [ForumBannerController::class, 'banner'])->whereUuid('image')->middleware(config('forum.public_middleware'))->name('forum.appearance.banner');
Route::post('/admin/forum/appearance/banner-image', [ForumBannerController::class, 'uploadBanner'])->middleware([...config('forum.admin_middleware'), PrivateForumResponse::class, 'throttle:20,1'])->name('forum.admin.appearance.banner.upload');

Route::middleware(['web', PrivateForumResponse::class])->group(function (): void {
    Route::get('/members/{uuid}', [AccountProfileController::class, 'show'])->whereUuid('uuid')->name('member.public-profile');
    Route::get('/members/{uuid}/avatar', [AccountProfileController::class, 'avatar'])->whereUuid('uuid')->name('member.avatar');
});

if (config('forum-install.standalone')) {
    Route::redirect('/', '/forum')->name('home');
    Route::get('/install', [ForumInstallController::class, 'show'])->name('forum.install.show');
    Route::post('/install', [ForumInstallController::class, 'store'])->middleware('throttle:10,1')->name('forum.install.store');
} else {
    Route::get('/', PortalController::class)->name('home');
}

if (config('forum.public_routes') && config('forum.write_routes')) {
    Route::middleware(['auth:web', 'account.active:web', PrivateForumResponse::class])->group(function () {
        Route::get('/member/notifications', [ForumNotificationsController::class, 'index'])->name('member.notifications');
        Route::post('/member/notifications/{notification}/read', [ForumNotificationsController::class, 'read'])
            ->whereUuid('notification')->name('member.notifications.read');
    });
}

Route::middleware('guest:web')->group(function () {

    Route::get(
        '/member/login',
        [MemberAuthController::class, 'showLogin']
    )->name('member.login');

    Route::post(
        '/member/login',
        [MemberAuthController::class, 'login']
    );

    Route::get(
        '/member/register',
        [MemberAuthController::class, 'showRegister']
    )->name('member.register');

    Route::post(
        '/member/register',
        [MemberAuthController::class, 'register']
    );

});

Route::middleware([
    'auth:web',
    'account.active:web',
    PrivateForumResponse::class,
])->group(function () {
    Route::get('/member/profile', [AccountProfileController::class, 'member'])->name('member.profile');
    Route::patch('/member/profile', [AccountProfileController::class, 'updateMember'])->middleware('throttle:10,1')->name('member.profile.update');

    Route::view(
        '/member/dashboard',
        'member.dashboard'
    )->name('member.dashboard');

    Route::post(
        '/member/logout',
        [MemberAuthController::class, 'logout']
    )->name('member.logout');

});

Route::prefix('admin')->group(function () {

    Route::middleware('guest:admin')->group(function () {

        Route::get(
            '/login',
            [AdminAuthController::class, 'showLogin']
        )->name('admin.login');

        Route::post(
            '/login',
            [AdminAuthController::class, 'login']
        );

    });

    Route::middleware([
        'auth:admin',
        'account.active:admin',
        PrivateForumResponse::class,
    ])->group(function () {

        Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
        Route::get('/forum/member-cards', [MemberCardController::class, 'index'])->name('admin.member-cards');
        Route::post('/forum/member-cards/settings', [MemberCardController::class, 'settings'])->middleware('throttle:30,1')->name('admin.member-cards.settings');
        Route::post('/forum/member-cards/decorations', [MemberCardController::class, 'decoration'])->middleware('throttle:30,1')->name('admin.member-cards.decorations.create');
        Route::patch('/forum/member-cards/decorations/{decoration}', [MemberCardController::class, 'decoration'])->middleware('throttle:30,1')->name('admin.member-cards.decorations.update');
        Route::post('/forum/member-cards/members/{member}/stats', [MemberCardController::class, 'stats'])->middleware('throttle:30,1')->name('admin.member-cards.stats');
        Route::post('/forum/member-cards/members/{member}/decorations', [MemberCardController::class, 'grant'])->middleware('throttle:30,1')->name('admin.member-cards.grant');
        Route::post('/dashboard/version', [DashboardController::class, 'version'])->middleware('throttle:6,1')->name('admin.dashboard.version');
        Route::get('/profile', [AccountProfileController::class, 'administrator'])->name('admin.profile');
        Route::patch('/profile', [AccountProfileController::class, 'updateAdministrator'])->middleware('throttle:10,1')->name('admin.profile.update');

        Route::post(
            '/logout',
            [AdminAuthController::class, 'logout']
        )->name('admin.logout');

    });

});

if (! config('forum-install.standalone')) {
    Route::prefix('member/listings')
        ->middleware([
            'auth:web',
            'account.active:web',
        ])
        ->group(function () {

            Route::get(
                '/',
                [
                    MemberListingController::class,
                    'index',
                ]
            )->name('member.listings.index');

            Route::get(
                '/create',
                [
                    MemberListingController::class,
                    'create',
                ]
            )->name('member.listings.create');

            Route::post('/{uuid}/images', [MemberListingImageController::class, 'store'])
                ->whereUuid('uuid')
                ->name('member.listings.images.store');

            Route::get('/{uuid}/images/{image}', [MemberListingImageController::class, 'show'])
                ->whereUuid('uuid')
                ->whereNumber('image')
                ->name('member.listings.images.show');

            Route::get(
                '/{uuid}/edit',
                [
                    MemberListingController::class,
                    'edit',
                ]
            )
                ->whereUuid('uuid')
                ->name('member.listings.edit');

            Route::patch(
                '/{uuid}',
                [
                    MemberListingController::class,
                    'update',
                ]
            )
                ->whereUuid('uuid')
                ->name('member.listings.update');

            Route::get(
                '/{uuid}',
                [
                    MemberListingController::class,
                    'show',
                ]
            )
                ->whereUuid('uuid')
                ->name('member.listings.show');

            Route::post(
                '/',
                [
                    MemberListingController::class,
                    'store',
                ]
            )->name('member.listings.store');

        });
}
