<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Auth\MemberAuthController;
use App\Http\Controllers\Marketplace\MemberListingController;
use App\Http\Controllers\Marketplace\MemberListingImageController;
use App\Http\Controllers\PortalController;
use Illuminate\Support\Facades\Route;

Route::get('/', PortalController::class)->name('home');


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
])->group(function () {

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
    ])->group(function () {

        Route::view(
            '/dashboard',
            'admin.dashboard'
        )->name('admin.dashboard');

        Route::post(
            '/logout',
            [AdminAuthController::class, 'logout']
        )->name('admin.logout');

    });

});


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
