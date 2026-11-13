<?php

namespace B2BMarket\ForumCore\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForumPost extends Model
{
    use SoftDeletes;

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ForumThread::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class);
    }

    #[Scope]
    protected function publiclyVisible(Builder $query): void
    {
        $query->where('forum_posts.status', 'published')->whereNull('forum_posts.deleted_at');
    }
}
