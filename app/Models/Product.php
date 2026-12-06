<?php

namespace App\Models;

use App\Enums\MediaType;
use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * @property int $id
 * @property int $product_category_id
 * @property string $name
 * @property string|null $suggested_rent_amount
 * @property int $quantity
 * @property ProductStatus $status
 * @property ProductLocation $current_location
 * @property int $rent_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'product_category_id',
    'name',
    'suggested_rent_amount',
    'quantity',
    'status',
    'current_location',
    'rent_count',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    const string MORPH_ALIAS = 'product';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ProductStatus::Active,
        'current_location' => ProductLocation::InStore,
        'quantity' => 1,
        'rent_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'suggested_rent_amount' => 'decimal:2',
            'quantity' => 'integer',
            'status' => ProductStatus::class,
            'current_location' => ProductLocation::class,
            'rent_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ProductCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'product_category_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Images and videos attached to the product, in display order.
     *
     * @return MorphMany<MediaAttachment, $this>
     */
    public function mediaAttachments(): MorphMany
    {
        return $this->morphMany(MediaAttachment::class, 'attachable')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The first image in the product's media order, used as its thumbnail in lists.
     * Videos are skipped, so a product whose cover is a video still shows a still image.
     *
     * @return MorphOne<MediaAttachment, $this>
     */
    public function coverImage(): MorphOne
    {
        return $this->morphOne(MediaAttachment::class, 'attachable')->ofMany(
            ['sort_order' => 'min', 'id' => 'min'],
            fn ($query) => $query->whereRelation('media', 'type', MediaType::Image),
        );
    }
}
