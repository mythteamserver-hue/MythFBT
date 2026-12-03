<?php

namespace B2BMarket\ForumCore\Models;

use B2BMarket\ForumCore\Identity\ForumAccess;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumThread extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'last_post_at' => 'datetime', 'metadata' => 'array'];
    }

    public function board(): BelongsTo
    {
        return $this->belongsTo(ForumBoard::class, 'forum_board_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(ForumPost::class, 'thread_id');
    }

    public function openingPost(): HasOne
    {
        return $this->hasOne(ForumPost::class, 'thread_id')->withTrashed()->oldestOfMany();
    }

    public function lastPost(): BelongsTo
    {
        return $this->belongsTo(ForumPost::class, 'last_post_id');
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->whereHas('board', fn (Builder $board) => $board->publiclyVisible());
        $this->publishedContent($query);
    }

    #[Scope]
    protected function readableBy(Builder $query, ForumAccess $access): void
    {
        $query->whereHas('board', fn (Builder $board) => $board->readableBy($access));
        $this->publishedContent($query);
    }

    #[Scope]
    protected function publishedContent(Builder $query): void
    {
        $query->whereIn('status', ['published', 'locked'])
            ->where('published_at', '<=', now())
            ->whereHas('openingPost', fn (Builder $post) => $post->publiclyVisible());
    }

    public function isLocked(): bool
    {
        return $this->is_locked || $this->status === 'locked';
    }

    public function refreshPostSummary(): void
    {
        $visible = $this->posts()->publiclyVisible();
        $last = (clone $visible)->latest('id')->first();
        $opening = $this->openingPost()->first();
        $replies = $opening ? $visible->where('id', '>', $opening->id)->count() : 0;

        $this->forceFill([
            'posts_count' => $replies,
            'last_post_id' => $last?->id,
            'last_post_at' => $last?->created_at,
        ])->save();
    }
}
