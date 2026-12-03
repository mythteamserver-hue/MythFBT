<?php

namespace App\Services\Community;

use App\Http\Controllers\Admin\ForumBannerController;
use B2BMarket\ForumCore\ForumAppearance;
use B2BMarket\ForumCore\Http\ForumAppearanceController;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Plugins\AppearancePlugin;
use B2BMarket\ForumCore\Plugins\ForumHook;
use B2BMarket\ForumCore\Plugins\PermissionPlugin;
use B2BMarket\ForumCore\Plugins\PluginAccess;
use B2BMarket\ForumCore\Plugins\PluginContext;
use B2BMarket\ForumCore\Plugins\PluginHealthCheck;
use B2BMarket\ForumCore\Plugins\PluginManifest;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use B2BMarket\ForumCore\Plugins\SurfacePlugin;
use B2BMarket\ForumCore\Plugins\ViewPlugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SecondaryBannerPlugin implements AppearancePlugin, PermissionPlugin, PluginHealthCheck, SurfacePlugin, ViewPlugin
{
    public const ID = 'b2bmarket/secondary-banner';

    public function manifest(): PluginManifest
    {
        return new PluginManifest(self::ID, '1.0.0', '^0.1', [ForumHook::AdminNavigation, ForumHook::PageHeader, ForumHook::BoardIcon, ForumHook::AppearanceFields, ForumHook::AppearanceScript]);
    }

    public function permissions(): array
    {
        return ['manage' => ['label' => '編輯與發布論壇二級橫幅', 'audience' => 'admin']];
    }

    public function routes(): array
    {
        return [
            ['name' => 'manage', 'path' => '', 'audience' => 'admin', 'methods' => ['GET'], 'permission' => 'manage', 'action' => [ForumAppearanceController::class, 'edit']],
            ['name' => 'board-art', 'path' => 'board-art/{asset}', 'audience' => 'public', 'methods' => ['GET'], 'action' => [ForumBannerController::class, 'boardArt']],
        ];
    }

    public function surfaces(PluginContext $context, array $settings): array
    {
        return $context->hook === ForumHook::AdminNavigation ? [['label' => '論壇二級橫幅', 'route' => 'admin.manage']] : [];
    }

    public function view(ForumHook $hook): ?string
    {
        if (in_array($hook, [ForumHook::AppearanceFields, ForumHook::AppearanceScript], true) && ! $this->canManage()) {
            return null;
        }

        return match ($hook) {
            ForumHook::PageHeader => 'community.secondary-banner',
            ForumHook::BoardIcon => 'community.board-art',
            ForumHook::AppearanceFields => 'community.banner-fields',
            ForumHook::AppearanceScript => 'community.banner-script',
            default => null,
        };
    }

    public function appearanceDefaults(): array
    {
        return ['secondary_banner_enabled' => false, 'secondary_banner_image' => '', 'secondary_banner_alt' => '', 'secondary_banner_link' => '',
            'secondary_banner_scope' => 'forum', 'secondary_banner_height' => 150, 'secondary_banner_mobile_height' => 80, 'secondary_banner_fit' => 'contain'];
    }

    public function validateAppearance(Request $request): array
    {
        if (! $this->canManage()) {
            foreach (array_keys($this->appearanceDefaults()) as $key) {
                abort_if($request->exists($key), 403);
            }

            return [];
        }
        $data = $request->validate([
            'secondary_banner_enabled' => ['sometimes', 'boolean'], 'secondary_banner_image' => ['nullable', 'uuid', 'exists:forum_banner_images,id'],
            'secondary_banner_alt' => ['nullable', 'string', 'max:160', 'regex:/^[^<>\p{C}]*$/u'],
            'secondary_banner_link' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'secondary_banner_scope' => ['sometimes', Rule::in(['forum', 'index', 'all'])],
            'secondary_banner_fit' => ['sometimes', Rule::in(['contain', 'cover'])],
            'secondary_banner_height' => ['sometimes', 'integer', 'between:60,400'], 'secondary_banner_mobile_height' => ['sometimes', 'integer', 'between:40,200'],
        ]);
        $previous = app(ForumAppearance::class)->state()['draft'];
        foreach ($this->appearanceDefaults() as $key => $default) {
            $value = array_key_exists($key, $data) ? $data[$key] : $previous[$key];
            $data[$key] = is_bool($default) ? (bool) $value : (is_int($default) ? (int) $value : ($value ?? ''));
        }
        if ($data['secondary_banner_enabled'] && $data['secondary_banner_image'] === '') {
            throw ValidationException::withMessages(['secondary_banner_image' => '請先上傳橫幅圖片。']);
        }

        return $data;
    }

    public function canManage(): bool
    {
        return app(PluginAccess::class)->allows(self::ID, 'manage', app(ForumIdentity::class)->administrator());
    }

    public function health(array $settings): array
    {
        $ready = Schema::hasTable('forum_banner_images');

        return ['status' => $ready ? 'pass' : 'fail', 'detail' => $ready ? '論壇橫幅儲存可用' : '請完成論壇橫幅資料庫更新'];
    }

    public static function enabled(): bool
    {
        return app(PluginRegistry::class)->enabledPlugin(self::ID, self::class) !== null;
    }
}
