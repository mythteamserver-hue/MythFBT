<?php

namespace App\Services\Portal;

use App\Models\Category;
use App\Models\Listing;
use App\Models\User;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use B2BMarket\ForumCore\Models\ForumThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PortalContent
{
    public static function invalidate(string $group, Model $model): void
    {
        $model->getConnection()->afterCommit(
            fn () => Cache::forever("portal:{$group}:revision", (string) Str::uuid()),
        );
    }

    public function load(bool $forumEnabled): array
    {
        $market = $this->cached('market', function (): array {
            $public = $this->publishedListing(Listing::query());
            $columns = ['id', 'title', 'price', 'currency'];

            return [
                'featured' => (clone $public)->where('views_count', '>', 0)
                    ->orderByDesc('views_count')->orderByDesc('id')->limit(4)->toBase()->get($columns)->map(fn ($row) => (array) $row)->all(),
                'latestListings' => (clone $public)->latest('published_at')->orderByDesc('id')->limit(6)
                    ->toBase()->get($columns)->map(fn ($row) => (array) $row)->all(),
                'listingCount' => $public->count(),
                'categories' => Category::query()->where('is_active', true)
                    ->whereHas('listings', $this->publishedListing(...))
                    ->withCount(['listings as public_listings_count' => $this->publishedListing(...)])
                    ->orderByDesc('public_listings_count')->orderBy('id')->limit(6)->get()->toArray(),
            ];
        });

        $access = $forumEnabled ? app(ForumAccess::class) : null;
        $audience = $forumEnabled ? app(ForumPermissions::class)->context($access->member())['id'] : null;
        $forum = $forumEnabled ? $this->cached('forum', function () use ($access): array {
            $public = ForumThread::query()->publiclyVisible()->readableBy($access);
            $discussion = (clone $public)->whereNotIn('thread_type', ['ANNOUNCEMENT', 'UPDATE']);
            $announcements = (clone $public)->where('thread_type', 'ANNOUNCEMENT');

            return [
                'announcements' => $this->threads(clone $announcements),
                'updates' => $this->threads((clone $public)->where('thread_type', 'UPDATE')),
                'hotThreads' => $this->threads((clone $discussion)->where('posts_count', '>', 0)->orderByDesc('posts_count')),
                'latestThreads' => $this->threads(clone $discussion),
                'maintenance' => $this->threads($announcements->whereJsonContains('metadata->maintenance', true), 1)[0] ?? null,
                'threadCount' => $public->count(),
            ];
        }, ':group-'.($audience ?? 'none')) : [];

        return $market + $forum + [
            'forumEnabled' => $forumEnabled,
            'memberCount' => $this->cached('members', fn () => User::query()->where('status', 'active')->count()),
        ];
    }

    private function publishedListing(Builder $query): Builder
    {
        return $query->where('status', Listing::STATUS_PUBLISHED)->where('published_at', '<=', now());
    }

    private function threads(Builder $query, int $limit = 5): array
    {
        return $query->with('board:id,slug')->orderByDesc('is_pinned')->latest('published_at')->orderByDesc('id')->limit($limit)
            ->get(['id', 'forum_board_id', 'title', 'slug', 'published_at', 'metadata'])->toArray();
    }

    private function cached(string $group, callable $load, string $audience = ''): mixed
    {
        $revision = Cache::get("portal:{$group}:revision", 'initial');

        return Cache::remember("portal:{$group}:snapshot:{$revision}{$audience}", 60, $load);
    }
}
