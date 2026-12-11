<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MeasurementSetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $order_item_id
 * @property int $measurement_template_id
 * @property int $measurement_template_version
 * @property string|null $measured_for
 * @property CarbonImmutable|null $taken_at
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable([
    'order_item_id',
    'measurement_template_id',
    'measurement_template_version',
    'measured_for',
    'taken_at',
    'notes',
])]
class MeasurementSet extends Model
{
    /** @use HasFactory<MeasurementSetFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'measurement_template_version' => 'integer',
            'taken_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<MeasurementTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MeasurementTemplate::class, 'measurement_template_id')->withTrashed();
    }

    /**
     * @return HasMany<MeasurementValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(MeasurementValue::class);
    }
}
