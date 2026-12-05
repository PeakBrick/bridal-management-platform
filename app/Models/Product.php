<?php

namespace App\Models;

use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $product_category_id
 * @property string $name
 * @property string $cleaning_amount
 * @property string|null $suggested_rent_amount
 * @property ProductStatus $status
 * @property ProductLocation $current_location
 * @property int $rent_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'product_category_id',
    'name',
    'cleaning_amount',
    'suggested_rent_amount',
    'status',
    'current_location',
    'rent_count',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'current_location' => 'in_store',
        'rent_count' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cleaning_amount' => 'decimal:2',
            'suggested_rent_amount' => 'decimal:2',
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
}
