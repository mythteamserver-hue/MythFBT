<?php

namespace App\Services\Community;

class DecorationCatalog
{
    public const MEDALS = ['star' => '初心之星', 'helper' => '熱心助人', 'creator' => '優質創作', 'expert' => '技術達人', 'trust' => '交易信譽', 'event' => '活動紀念', 'veteran' => '元老會員', 'honor' => '榮耀典藏'];

    public const TITLES = ['traveler' => '見習旅人', 'starlight' => '星光行者', 'guardian' => '翡翠守望', 'sage' => '紫晶賢者', 'navigator' => '黃金領航', 'myth' => '神話典藏'];

    public static function all(): array
    {
        $assets = [];
        foreach (['badge' => self::MEDALS, 'title' => self::TITLES] as $kind => $names) {
            $index = 0;
            foreach ($names as $id => $name) {
                $columns = $kind === 'badge' ? 4 : 2;
                $rows = $kind === 'badge' ? 2 : 3;
                $assets[$id] = ['name' => $name, 'kind' => $kind, 'width' => $kind === 'badge' ? 64 : 256, 'height' => 64,
                    'columns' => $columns, 'rows' => $rows, 'x' => ($index % $columns) * 100 / ($columns - 1), 'y' => intdiv($index, $columns) * 100 / ($rows - 1)];
                $index++;
            }
        }

        return $assets;
    }

    public static function art(?string $id): ?array
    {
        if (! $id || ! isset(self::all()[$id])) {
            return null;
        }

        $asset = self::all()[$id];

        return $asset + ['url' => route('forum.member-card.builtin', ['asset' => $asset['kind'] === 'badge' ? 'star' : 'traveler'])];
    }

    public static function path(string $id): string
    {
        abort_unless(isset(self::all()[$id]), 404);

        return resource_path('community/'.(self::all()[$id]['kind'] === 'badge' ? 'medals' : 'nameplates').'.png');
    }
}
