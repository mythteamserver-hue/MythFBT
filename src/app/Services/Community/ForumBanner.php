<?php

namespace App\Services\Community;

use B2BMarket\ForumCore\ForumAppearance;
use B2BMarket\ForumCore\Identity\ForumActor;
use B2BMarket\ForumCore\Identity\ForumIdentity;
use B2BMarket\ForumCore\Identity\ForumRole;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ForumBanner
{
    public function store(UploadedFile $image, ForumActor $actor, ?string $ip): string
    {
        abort_unless(SecondaryBannerPlugin::enabled(), 404);
        abort_unless(in_array($actor->role, [ForumRole::Admin, ForumRole::SuperAdmin], true), 403);
        validator(['image' => $image], ['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:2048', 'dimensions:max_width=2560,max_height=1024']])->validate();
        abort_unless(app(SecondaryBannerPlugin::class)->canManage(), 403);
        $path = $image->store('forum-banners', 'local');
        abort_unless(is_string($path), 500);
        try {
            return DB::transaction(function () use ($path, $actor, $ip): string {
                $id = Str::uuid()->toString();
                DB::table('forum_banner_images')->insert(['id' => $id, 'path' => $path, 'admin_id' => $actor->id, 'created_at' => now()]);
                DB::table('forum_moderation_logs')->insert(['admin_id' => $actor->id, 'action' => 'appearance.banner.upload', 'target_type' => 'forum_banner', 'target_id' => 0,
                    'metadata' => json_encode(['image_id' => $id]), 'ip' => $ip, 'created_at' => now()]);

                return $id;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    public function response(string $id): StreamedResponse
    {
        abort_unless(SecondaryBannerPlugin::enabled(), 404);
        $published = app(ForumAppearance::class)->current();
        if (! $published['secondary_banner_enabled'] || $published['secondary_banner_image'] !== $id) {
            $actor = app(ForumIdentity::class)->administrator();
            abort_unless($actor && in_array($actor->role, [ForumRole::Admin, ForumRole::SuperAdmin], true) && app(SecondaryBannerPlugin::class)->canManage(), 404);
        }
        [$path,$mime] = $this->file($id);

        return Storage::disk('local')->response($path, headers: ['Content-Type' => $mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'; sandbox"]);
    }

    public function previewSource(string $id, ForumActor $actor): string
    {
        abort_unless(SecondaryBannerPlugin::enabled(), 404);
        abort_unless(in_array($actor->role, [ForumRole::Admin, ForumRole::SuperAdmin], true), 403);
        abort_unless(app(SecondaryBannerPlugin::class)->canManage(), 403);
        [$path,$mime] = $this->file($id);

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($path));
    }

    private function file(string $id): array
    {
        $image = DB::table('forum_banner_images')->where('id', $id)->firstOrFail();
        abort_unless(preg_match('~^forum-banners/[A-Za-z0-9]+\.(jpg|jpeg|png|webp|gif)$~D', $image->path), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($image->path), 404);
        $mime = $disk->mimeType($image->path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true), 404);

        return [$image->path, $mime];
    }
}
