<?php

namespace App\Services\Community;

use App\Http\Controllers\Admin\MemberCardController;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PermissionPlugin;
use B2BMarket\ForumCore\Plugins\PluginContext;
use B2BMarket\ForumCore\Plugins\PluginHealthCheck;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use B2BMarket\ForumCore\Plugins\SurfacePlugin;
use B2BMarket\ForumCore\Plugins\ViewPlugin;
use Illuminate\Support\Facades\Schema;

class MemberCardsPlugin implements PermissionPlugin, PluginHealthCheck, SurfacePlugin, ViewPlugin
{
    public const ID = 'b2bmarket/member-cards';

    public function manifest(): PluginManifest
    {
        return new PluginManifest(self::ID, '1.0.0', '^0.1', [ForumHook::AdminNavigation, ForumHook::ThreadAuthor]);
    }

    public function permissions(): array
    {
        return ['manage' => ['label' => '管理獎牌、橫牌與會員狀態條', 'audience' => 'admin']];
    }

    public function routes(): array
    {
        return [['name' => 'manage', 'path' => '', 'audience' => 'admin', 'methods' => ['GET'], 'permission' => 'manage', 'action' => [MemberCardController::class, 'index']]];
    }

    public function surfaces(PluginContext $context, array $settings): array
    {
        return $context->hook === ForumHook::AdminNavigation ? [['label' => '勳章／橫牌與狀態條', 'route' => 'admin.manage']] : [];
    }

    public function view(ForumHook $hook): ?string
    {
        return $hook === ForumHook::ThreadAuthor ? 'community.thread-author' : null;
    }

    public function health(array $settings): array
    {
        $ready = Schema::hasColumns('forum_decorations', ['display_width', 'display_height', 'builtin_asset']) && Schema::hasTable('forum_exp_events');

        return ['status' => $ready ? 'pass' : 'fail', 'detail' => $ready ? '獎牌、會員數值及素材可用' : '請完成獎牌資料庫更新'];
    }

    public static function enabled(): bool
    {
        return app(PluginRegistry::class)->enabledPlugin(self::ID, self::class) !== null;
    }
}
