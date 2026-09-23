<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'listing_id',
        'path',
        'alt_text',
        'sort_order',
        'is_cover',
        'width',
        'height',
    ];


    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_cover' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }


    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
