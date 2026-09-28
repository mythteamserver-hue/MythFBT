<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Listing extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const TYPE_SECOND_HAND = 'SECOND_HAND';
    public const TYPE_NEW = 'NEW';
    public const TYPE_PROXY = 'PROXY';
    public const TYPE_SERVICE = 'SERVICE';

    public const TYPES = [
        self::TYPE_SECOND_HAND,
        self::TYPE_NEW,
        self::TYPE_PROXY,
        self::TYPE_SERVICE,
    ];


    public const CONDITION_NEW = 'NEW';
    public const CONDITION_LIKE_NEW = 'LIKE_NEW';
    public const CONDITION_GOOD = 'GOOD';
    public const CONDITION_NORMAL = 'NORMAL';
    public const CONDITION_POOR = 'POOR';

    public const CONDITIONS = [
        self::CONDITION_NEW,
        self::CONDITION_LIKE_NEW,
        self::CONDITION_GOOD,
        self::CONDITION_NORMAL,
        self::CONDITION_POOR,
    ];


    public const STATUS_DRAFT = 'draft';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_SOLD = 'sold';
    public const STATUS_HIDDEN = 'hidden';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ARCHIVED = 'archived';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_PENDING,
        self::STATUS_PUBLISHED,
        self::STATUS_RESERVED,
        self::STATUS_SOLD,
        self::STATUS_HIDDEN,
        self::STATUS_REJECTED,
        self::STATUS_ARCHIVED,
    ];

    public const EDITABLE_STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_REJECTED,
        self::STATUS_HIDDEN,
    ];


    protected $fillable = [
        'user_id',
        'category_id',
        'listing_type',
        'item_condition',
        'title',
        'slug',
        'description',
        'price',
        'currency',
        'quantity',
        'is_negotiable',
        'city',
        'district',
        'status',
        'views_count',
        'published_at',
        'sold_at',
    ];


    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'quantity' => 'integer',
            'is_negotiable' => 'boolean',
            'views_count' => 'integer',
            'published_at' => 'datetime',
            'sold_at' => 'datetime',
        ];
    }


    protected static function booted(): void
    {
        static::creating(function (Listing $listing): void {

            if (
                $listing->uuid === null ||
                $listing->uuid === ''
            ) {
                $listing->uuid = Str::uuid()->toString();
            }
        });
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }


    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }


    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function coverImage(): HasOne
    {
        return $this->hasOne(ListingImage::class)
            ->where('is_cover', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
