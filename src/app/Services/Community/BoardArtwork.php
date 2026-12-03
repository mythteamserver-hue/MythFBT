<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\Models\ForumBoard;

final class BoardArtwork
{
    private const POSITIONS = [
        'updates' => [0, 0], 'marketplace' => [1, 0], 'second-hand' => [2, 0],
        'proxy' => [0, 1], 'services' => [1, 1], 'issues' => [2, 1],
        'suggestions' => [0, 2], 'guides' => [1, 2], 'general' => [2, 2],
    ];

    /** @return array{id:string,asset:string,column:int,row:int} */
    public static function forBoard(ForumBoard $board): array
    {
        $key = $board->icon === 'official-announcement' ? 'official' : ($board->icon ?: $board->slug);
        if ($key === 'official') {
            return ['id' => 'official', 'asset' => 'official-announcement', 'column' => 0, 'row' => 0];
        }
        $key = array_key_exists($key, self::POSITIONS) ? $key : (array_key_exists($board->slug, self::POSITIONS) ? $board->slug : 'general');
        [$column, $row] = self::POSITIONS[$key];

        return ['id' => $key, 'asset' => 'board-icons', 'column' => $column, 'row' => $row];
    }
}
