<?php

namespace B2BMarket\ForumCore\Models;

use B2BMarket\ForumCore\ForumBoardTree;
use B2BMarket\ForumCore\ForumPermissions;
use B2BMarket\ForumCore\Identity\ForumAccess;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForumBoard extends Model
{
    public function allowsImages(): bool
    {
        return app(ForumBoardTree::class)->safety($this->id)[0] === 0;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ForumCategory::class, 'forum_category_id');
    }

    public function threads(): HasMany
    {
        return $this->hasMany(ForumThread::class);
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        app(ForumPermissions::class)->scopeRead($query, null, ['none']);
    }

    #[Scope]
    protected function readableBy(Builder $query, ForumAccess $access): void
    {
        app(ForumPermissions::class)->scopeRead($query, $access->member(), $access->ageLevels());
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(ForumBoardTree::class)->clear());
        static::deleted(fn () => app(ForumBoardTree::class)->clear());
    }
}
