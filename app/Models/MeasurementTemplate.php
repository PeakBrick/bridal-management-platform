<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\MeasurementTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $version
 * @property bool $is_active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['name', 'description', 'version', 'is_active'])]
class MeasurementTemplate extends Model
{
    /** @use HasFactory<MeasurementTemplateFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'version' => 1,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<MeasurementField, $this, MeasurementTemplateField, 'templateField'>
     */
    public function fields(): BelongsToMany
    {
        return $this->belongsToMany(MeasurementField::class, 'measurement_template_fields')
            ->using(MeasurementTemplateField::class)
            ->as('templateField')
            ->withPivot(['id', 'label', 'is_required', 'unit', 'position'])
            ->withTimestamps()
            ->orderByPivot('position');
    }

    /**
     * @return HasMany<MeasurementTemplateField, $this>
     */
    public function templateFields(): HasMany
    {
        return $this->hasMany(MeasurementTemplateField::class)->orderBy('position');
    }

    /**
     * @return HasMany<ProductCategory, $this>
     */
    public function productCategories(): HasMany
    {
        return $this->hasMany(ProductCategory::class);
    }

    /**
     * @return HasMany<MeasurementSet, $this>
     */
    public function measurementSets(): HasMany
    {
        return $this->hasMany(MeasurementSet::class);
    }
}
