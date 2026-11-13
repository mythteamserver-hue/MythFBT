<?php

namespace B2BMarket\ForumCore\Models;

use B2BMarket\ForumCore\Identity\ForumAccess;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForumBoard extends Model
{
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
        $this->filterAccess($query, ['guest'], ['none']);
    }

    #[Scope]
    protected function readableBy(Builder $query, ForumAccess $access): void
    {
        $this->filterAccess($query, $access->boardRoles(), $access->ageLevels());
    }

    private function filterAccess(Builder $query, array $roles, array $ageLevels): void
    {
        $query->where('is_active', true)->whereIn('minimum_role', $roles)->whereIn('age_requirement', $ageLevels)
            ->whereHas('category', fn (Builder $category) => $category->where('is_active', true));
    }
}
