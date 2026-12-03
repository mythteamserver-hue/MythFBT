<?php

namespace B2BMarket\ForumCore;

use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumRole;
use B2BMarket\ForumCore\Plugins\AppearancePlugin;
use B2BMarket\ForumCore\Plugins\PluginRegistry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ForumAppearance
{
    private ?array $published = null;

    public const DEFAULTS = [
        'site_name' => 'B2BMarket', 'tagline' => '討論區',
        'welcome_text' => '', 'primary_color' => '#175282',
        'nav_color' => '#133657', 'page_color' => '#eef2f6',
        'content_width' => 1120, 'density' => 'comfortable', 'board_columns' => 3,
    ];

    public static function defaults(): array
    {
        $defaults = self::DEFAULTS;
        foreach (app(PluginRegistry::class)->all() as $plugin) {
            if ($plugin instanceof AppearancePlugin) {
                $defaults += $plugin->appearanceDefaults();
            }
        }

        return $defaults;
    }

    public function state(): array
    {
        $row = DB::table('forum_settings')->where('key', 'appearance')->first();
        $value = $row ? json_decode($row->value, true, flags: JSON_THROW_ON_ERROR) : [];

        return [
            'draft' => array_replace(self::defaults(), $value['draft'] ?? []),
            'published' => array_replace(self::defaults(), $value['published'] ?? []),
            'revision' => $row?->revision ?? 0,
        ];
    }

    public function current(): array
    {
        return $this->published ??= array_replace(self::defaults(), Cache::remember('forum:appearance:published', 60, fn (): array => $this->state()['published']));
    }

    public function save(array $settings, int $revision, bool $publish, ForumActor $actor, ?string $ip): int
    {
        abort_unless(in_array($actor->role, [ForumRole::Admin, ForumRole::SuperAdmin], true), 403);

        return DB::transaction(function () use ($settings, $revision, $publish, $actor, $ip): int {
            DB::table('forum_settings')->insertOrIgnore([
                'key' => 'appearance', 'value' => json_encode(['draft' => self::defaults(), 'published' => self::defaults()]),
                'revision' => 0, 'updated_at' => now(),
            ]);
            $row = DB::table('forum_settings')->where('key', 'appearance')->lockForUpdate()->first();
            if ((int) $row->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => '風格已被其他管理員更新，請重新載入後再編輯。']);
            }
            $value = json_decode($row->value, true, flags: JSON_THROW_ON_ERROR);
            $previous = $value[$publish ? 'published' : 'draft'] ?? self::defaults();
            $value['draft'] = array_replace(self::defaults(), $value['draft'] ?? [], array_intersect_key($settings, self::defaults()));
            if ($publish) {
                $value['published'] = $value['draft'];
            }
            $nextRevision = $revision + 1;
            DB::table('forum_settings')->where('key', 'appearance')->update([
                'value' => json_encode($value, JSON_THROW_ON_ERROR), 'revision' => $nextRevision,
                'updated_by' => $actor->id, 'updated_at' => now(),
            ]);
            DB::table('forum_moderation_logs')->insert([
                'admin_id' => $actor->id, 'action' => $publish ? 'appearance.publish' : 'appearance.draft',
                'target_type' => 'appearance', 'target_id' => 0,
                'metadata' => json_encode(['revision' => $nextRevision, 'changed' => array_keys(array_diff_assoc($value['draft'], $previous)), 'previous' => $previous, 'settings' => $value['draft']], JSON_THROW_ON_ERROR),
                'ip' => $ip, 'created_at' => now(),
            ]);
            if ($publish) {
                DB::afterCommit(function (): void {
                    $this->published = null;
                    Cache::forget('forum:appearance:published');
                });
            }

            return $nextRevision;
        });
    }

    public static function boardColumns(array $settings): int
    {
        $columns = (int) ($settings['board_columns'] ?? 3);

        return in_array($columns, [2, 3, 4, 5], true) ? $columns : 3;
    }

    public static function contrastRatio(string $first, string $second): float
    {
        $luminance = function (string $color): float {
            $rgb = array_map(function (string $channel): float {
                $value = hexdec($channel) / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($color, '#'), 2));

            return $rgb[0] * 0.2126 + $rgb[1] * 0.7152 + $rgb[2] * 0.0722;
        };
        $a = $luminance($first);
        $b = $luminance($second);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    public static function navigationInk(string $background): string
    {
        return self::contrastRatio($background, '#ffffff') >= 4.5 ? '#ffffff' : '#000000';
    }
}
