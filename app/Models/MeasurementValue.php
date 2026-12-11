<?php

namespace App\Models;

use App\Enums\MeasurementUnit;
use Carbon\CarbonImmutable;
use Database\Factories\MeasurementValueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $measurement_set_id
 * @property int $measurement_template_field_id
 * @property string|null $value
 * @property MeasurementUnit|null $unit
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['measurement_set_id', 'measurement_template_field_id', 'value', 'unit', 'notes'])]
class MeasurementValue extends Model
{
    /** @use HasFactory<MeasurementValueFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => MeasurementUnit::class,
        ];
    }

    /**
     * @return BelongsTo<MeasurementSet, $this>
     */
    public function measurementSet(): BelongsTo
    {
        return $this->belongsTo(MeasurementSet::class);
    }

    /**
     * @return BelongsTo<MeasurementTemplateField, $this>
     */
    public function templateField(): BelongsTo
    {
        return $this->belongsTo(MeasurementTemplateField::class, 'measurement_template_field_id');
    }
}
