<?php

namespace App\Models;

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use Carbon\CarbonImmutable;
use Database\Factories\MeasurementFieldFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string $key
 * @property string|null $description
 * @property MeasurementSection $section
 * @property MeasurementInputType $input_type
 * @property MeasurementUnit|null $default_unit
 * @property list<string>|null $options
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'key', 'description', 'section', 'input_type', 'default_unit', 'options'])]
class MeasurementField extends Model
{
    /** @use HasFactory<MeasurementFieldFactory> */
    use HasFactory;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'input_type' => 'number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_type' => MeasurementInputType::class,
            'section' => MeasurementSection::class,
            'default_unit' => MeasurementUnit::class,
            'options' => 'array',
        ];
    }

    /**
     * @return BelongsToMany<MeasurementTemplate, $this, MeasurementTemplateField, 'templateField'>
     */
    public function templates(): BelongsToMany
    {
        return $this->belongsToMany(MeasurementTemplate::class, 'measurement_template_fields')
            ->using(MeasurementTemplateField::class)
            ->as('templateField')
            ->withPivot(['id', 'label', 'is_required', 'unit', 'position'])
            ->withTimestamps();
    }
}
