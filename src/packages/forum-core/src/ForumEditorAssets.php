<?php

namespace B2BMarket\ForumCore;

class ForumEditorAssets
{
    public const FILES = ['editor.js' => 'text/javascript', 'editor.css' => 'text/css', 'LICENSES.txt' => 'text/plain'];

    public static function path(string $asset): string
    {
        abort_unless(isset(self::FILES[$asset]), 404);

        return __DIR__.'/../resources/editor/build/'.$asset;
    }

    public static function url(string $asset): string
    {
        $path = self::path($asset);
        abort_unless(is_file($path), 503, '論壇編輯器尚未建置。');

        return route('forum.editor.asset', ['asset' => $asset, 'v' => hash_file('sha256', $path)]);
    }
}
