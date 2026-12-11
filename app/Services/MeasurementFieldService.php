<?php

namespace App\Services;

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use DomainException;
use Illuminate\Support\Str;

/**
 * Saves and removes the measurements (bust, waist, hips…) that templates are built from.
 */
class MeasurementFieldService
{
    /**
     * @param  array{name: string, key: string, description: string|null, section: MeasurementSection, input_type: MeasurementInputType, default_unit: MeasurementUnit|null, options: list<string>}  $attributes
     */
    public function save(?MeasurementField $field, array $attributes): MeasurementField
    {
        $field ??= new MeasurementField;

        $field->fill([
            'name' => trim($attributes['name']),
            'key' => $this->keyFor($attributes['key']),
            'description' => $attributes['description'] ?: null,
            'section' => $attributes['section'],
            'input_type' => $attributes['input_type'],
            'default_unit' => $attributes['default_unit'],
            'options' => $attributes['input_type'] === MeasurementInputType::Select ? $attributes['options'] : null,
        ])->save();

        return $field;
    }

    /**
     * The stable, code-friendly key for a field, e.g. "Shoulder to hem" becomes "shoulder_to_hem".
     */
    public function keyFor(string $value): string
    {
        return Str::slug($value, '_');
    }

    /**
     * Splits one-option-per-line text into a clean list of select options.
     *
     * @return list<string>
     */
    public function parseOptions(string $text): array
    {
        return collect(preg_split('/\R/', $text))
            ->map(fn (string $option): string => trim($option))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * A field can only be deleted once no template uses it.
     */
    public function canDelete(MeasurementField $field): bool
    {
        return ! $field->templates()->exists();
    }

    /**
     * @throws DomainException when a template still uses the field.
     */
    public function delete(MeasurementField $field): void
    {
        if (! $this->canDelete($field)) {
            throw new DomainException('A measurement field that is used by a template cannot be deleted.');
        }

        $field->delete();
    }
}
