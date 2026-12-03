<?php

namespace App\Services\Shop;

use App\Http\Controllers\Admin\ShopController;
use App\Http\Controllers\Shop\MemberShopController;
use App\Http\Controllers\Shop\PublicShopController;
use App\Models\SellerProfile;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PermissionPlugin;
use B2BMarket\ForumCore\Plugins\PluginContext;
use B2BMarket\ForumCore\Plugins\PluginHealthCheck;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\SurfacePlugin;
use Illuminate\Support\Facades\Schema;

class ShopPlugin implements PermissionPlugin, PluginHealthCheck, SurfacePlugin
{
    public const ID = 'b2bmarket/shop';

    public function manifest(): PluginManifest
    {
        return new PluginManifest(self::ID, '1.0.0', '^0.1', [ForumHook::PublicNavigation, ForumHook::MemberNavigation, ForumHook::MemberDashboard, ForumHook::AdminNavigation, ForumHook::AdminDashboard, ForumHook::PublicProfile]);
    }

    public function permissions(): array
    {
        return ['manage' => ['label' => '申請與管理自己的店鋪', 'audience' => 'member'], 'review' => ['label' => '審核與停權店鋪', 'audience' => 'admin']];
    }

    public function routes(): array
    {
        return [
            ['name' => 'index', 'path' => '', 'audience' => 'public', 'methods' => ['GET'], 'action' => [PublicShopController::class, 'index']],
            ['name' => 'show', 'path' => 'shops/{slug}', 'audience' => 'public', 'methods' => ['GET'], 'action' => [PublicShopController::class, 'show']],
            ['name' => 'item', 'path' => 'shops/{slug}/items/{listing}', 'audience' => 'public', 'methods' => ['GET'], 'action' => [PublicShopController::class, 'item']],
            ['name' => 'image', 'path' => 'shops/{slug}/items/{listing}/images/{image}', 'audience' => 'public', 'methods' => ['GET'], 'action' => [PublicShopController::class, 'image']],
            ['name' => 'manage', 'path' => '', 'audience' => 'member', 'methods' => ['GET', 'POST'], 'permission' => 'manage', 'action' => [MemberShopController::class, 'manage']],
            ['name' => 'preview', 'path' => 'preview', 'audience' => 'member', 'methods' => ['POST'], 'permission' => 'manage', 'action' => [MemberShopController::class, 'preview']],
            ['name' => 'review', 'path' => '', 'audience' => 'admin', 'methods' => ['GET'], 'permission' => 'review', 'action' => [ShopController::class, 'index']],
            ['name' => 'decide', 'path' => '{shop}', 'audience' => 'admin', 'methods' => ['POST'], 'permission' => 'review', 'action' => [ShopController::class, 'decide']],
        ];
    }

    public function surfaces(PluginContext $context, array $settings): array
    {
        if ($context->hook === ForumHook::PublicProfile) {
            $shop = app(ShopService::class)->publicShops()->where('user_id', $context->profileUserId)->first();

            return $shop ? [['label' => $shop->shop_name, 'route' => 'public.show', 'parameters' => ['slug' => $shop->shop_slug]]] : [];
        }

        return match ($context->hook) {
            ForumHook::PublicNavigation => [['label' => '店鋪目錄', 'route' => 'public.index']],
            ForumHook::MemberNavigation, ForumHook::MemberDashboard => [['label' => '我的店鋪', 'route' => 'member.manage', 'text' => '申請店鋪、查看審核結果與維護店鋪介紹。']],
            ForumHook::AdminNavigation => [['label' => '店鋪審核', 'route' => 'admin.review']],
            ForumHook::AdminDashboard => [['label' => '店鋪申請', 'route' => 'admin.review', 'text' => '待審核店鋪：'.SellerProfile::where('status', 'pending')->count()]],
            default => [],
        };
    }

    public function health(array $settings): array
    {
        $ready = Schema::hasColumns('seller_profiles', ['user_id', 'shop_slug', 'description', 'revision', 'reviewed_by']) && Schema::hasTable('listings') && Schema::hasTable('listing_images');

        return ['status' => $ready ? 'pass' : 'fail', 'detail' => $ready ? '共用店鋪、商品與圖片資料表可用' : 'Shop 所需資料表或遷移尚未就緒'];
    }
}
