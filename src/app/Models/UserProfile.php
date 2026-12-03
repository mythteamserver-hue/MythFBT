<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    protected function casts(): array
    {
        return ['is_public' => 'boolean'];
    }

    protected $fillable = [
        'user_id',
        'display_name',
        'phone',
        'avatar_path',
        'bio',
        'city',
        'district',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
