<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\Http\RevalidatingImageResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final readonly class ForumImageAssets
{
    public function __construct(private Request $request) {}

    public function response(string $source, int $maxWidth, int $maxHeight): RevalidatingImageResponse
    {
        return new RevalidatingImageResponse($this->derivative($source, $maxWidth, $maxHeight), $this->request);
    }

    private function derivative(string $source, int $maxWidth, int $maxHeight): string
    {
        abort_unless(is_file($source), 404);
        $info = getimagesize($source);
        abort_unless($info && $info[2] === IMAGETYPE_PNG && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= 16000000, 404);
        $scale = min(1, $maxWidth / $info[0], $maxHeight / $info[1]);
        if ($scale >= 1 || ! function_exists('imagecreatefrompng')) {
            return $source;
        }
        $width = max(1, (int) floor($info[0] * $scale));
        $height = max(1, (int) floor($info[1] * $scale));
        $key = hash('sha256', 'png-v1|'.hash_file('sha256', $source).'|'.$width.'x'.$height);
        $disk = Storage::disk('local');
        $relative = 'forum-image-cache/'.$key.'.png';
        $target = $disk->path($relative);
        if (is_file($target)) {
            return $target;
        }
        abort_unless($disk->makeDirectory('forum-image-cache'), 503);
        $original = imagecreatefrompng($source);
        abort_unless($original, 404);
        $image = imagecreatetruecolor($width, $height);
        abort_unless($image, 503);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        abort_unless(imagecopyresampled($image, $original, 0, 0, 0, 0, $width, $height, $info[0], $info[1]), 503);
        $temporary = tempnam(dirname($target), '.image-');
        abort_unless(is_string($temporary), 503);
        try {
            abort_unless(imagepng($image, $temporary, 9), 503);
            if (! is_file($target)) {
                abort_unless(rename($temporary, $target), 503);
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        return $target;
    }
}
