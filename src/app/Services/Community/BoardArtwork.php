<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\Models\ForumBoard;

final class BoardArtwork
{
    private const ASSETS = [
        'official' => 'official-announcement', 'updates' => 'board-updates',
        'marketplace' => 'board-marketplace', 'second-hand' => 'board-second-hand',
        'proxy' => 'board-proxy', 'services' => 'board-services', 'issues' => 'board-issues',
        'suggestions' => 'board-suggestions', 'guides' => 'board-guides', 'general' => 'board-general',
    ];

    /** @return array{id:string,asset:string} */
    public static function forBoard(ForumBoard $board): array
    {
        $key = $board->icon === 'official-announcement' ? 'official' : ($board->icon ?: $board->slug);
        $key = array_key_exists($key, self::ASSETS) ? $key : (array_key_exists($board->slug, self::ASSETS) ? $board->slug : 'general');

        return ['id' => $key, 'asset' => self::ASSETS[$key]];
    }

    /** @return array<string,string> Fixed public asset IDs; never resolve a request as a path. */
    public static function files(): array
    {
        $files = ['board-icons' => 'board-icons.png'];
        foreach (self::ASSETS as $asset) {
            $files[$asset] = $asset.'.png';
        }

        return $files;
    }
}
