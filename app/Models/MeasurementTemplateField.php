<?php

namespace App\Models;

use App\Enums\MeasurementUnit;
use Carbon\CarbonImmutable;
use Database\Factories\MeasurementTemplateFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $id
 * @property int $measurement_template_id
 * @property int $measurement_field_id
 * @property string|null $label
 * @property bool $is_required
 * @property MeasurementUnit|null $unit
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Table('measurement_template_fields', incrementing: true)]
#[Fillable([
    'measurement_template_id',
    'measurement_field_id',
    'label',
    'is_required',
    'unit',
    'position',
])]
class MeasurementTemplateField extends Pivot
{
    /** @use HasFactory<MeasurementTemplateFieldFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'position' => 'integer',
            'unit' => MeasurementUnit::class,
        ];
    }

    /**
     * @return BelongsTo<MeasurementTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MeasurementTemplate::class, 'measurement_template_id');
    }

    /**
     * @return BelongsTo<MeasurementField, $this>
     */
    public function field(): BelongsTo
    {
        return $this->belongsTo(MeasurementField::class, 'measurement_field_id');
    }

    /**
     * @return HasMany<MeasurementValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(MeasurementValue::class, 'measurement_template_field_id');
    }
}
