<?php

namespace B2BMarket\ForumCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ForumCategory extends Model
{
    public function boards(): HasMany
    {
        return $this->hasMany(ForumBoard::class);
    }
}
