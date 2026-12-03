<?php

namespace B2BMarket\ForumCore\Models;

use B2BMarket\ForumCore\ForumBoardTree;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForumCategory extends Model
{
    protected static function booted(): void
    {
        static::saved(fn () => app(ForumBoardTree::class)->clear());
        static::deleted(fn () => app(ForumBoardTree::class)->clear());
    }

    public function boards(): HasMany
    {
        return $this->hasMany(ForumBoard::class);
    }
}
