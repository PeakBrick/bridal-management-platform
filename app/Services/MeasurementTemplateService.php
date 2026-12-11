<?php

namespace App\Services;

use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\ProductCategory;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Saves measurement templates and the ordered list of fields each one asks for.
 */
class MeasurementTemplateService
{
    /**
     * @param  array{name: string, description: string|null, is_active: bool}  $attributes
     */
    public function save(?MeasurementTemplate $template, array $attributes): MeasurementTemplate
    {
        $template ??= new MeasurementTemplate;

        $template->fill([
            'name' => trim($attributes['name']),
            'description' => $attributes['description'] ?: null,
            'is_active' => $attributes['is_active'],
        ])->save();

        return $template;
    }

    /**
     * Templates a product category can be linked to, keyed by id: every active template,
     * plus the one the category already uses even if it has since been deactivated.
     *
     * @return array<int, string>
     */
    public function selectableFor(?ProductCategory $category): array
    {
        $linkedTemplateId = $category?->measurement_template_id;

        return MeasurementTemplate::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($linkedTemplateId, fn ($query) => $query->orWhere('id', $linkedTemplateId)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Measurement fields that can be put on the template, keyed by id: every field not already on it,
     * plus the one on the entry being edited.
     *
     * @return array<int, string>
     */
    public function addableFields(MeasurementTemplate $template, ?int $editingTemplateFieldId = null): array
    {
        $usedFieldIds = $template->templateFields()
            ->when($editingTemplateFieldId, fn ($query) => $query->whereKeyNot($editingTemplateFieldId))
            ->pluck('measurement_field_id');

        return MeasurementField::query()
            ->whereNotIn('id', $usedFieldIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Archives the template and unlinks it from any product category that used it as a default.
     * Measurement sets already taken keep pointing at it.
     */
    public function delete(MeasurementTemplate $template): void
    {
        DB::transaction(function () use ($template): void {
            $template->productCategories()->update(['measurement_template_id' => null]);
            $template->delete();
        });
    }

    /**
     * Adds a field to the end of the template, or updates how the template presents an existing one.
     * The underlying measurement field of an existing entry never changes, so recorded values keep their meaning.
     *
     * @param  array{measurement_field_id: int, label: string|null, unit: MeasurementUnit|null, is_required: bool}  $attributes
     */
    public function saveField(MeasurementTemplate $template, ?MeasurementTemplateField $templateField, array $attributes): MeasurementTemplateField
    {
        if ($templateField === null) {
            $templateField = new MeasurementTemplateField([
                'measurement_template_id' => $template->id,
                'measurement_field_id' => $attributes['measurement_field_id'],
                'position' => (int) $template->templateFields()->max('position') + 1,
            ]);
        }

        $templateField->fill([
            'label' => $attributes['label'] ?: null,
            'unit' => $attributes['unit'],
            'is_required' => $attributes['is_required'],
        ])->save();

        return $templateField;
    }

    /**
     * A field can only be removed from a template while no measurements have been recorded against it.
     */
    public function canRemoveField(MeasurementTemplateField $templateField): bool
    {
        return ! $templateField->values()->exists();
    }

    /**
     * @throws DomainException when measurements have been recorded against the field.
     */
    public function removeField(MeasurementTemplateField $templateField): void
    {
        if (! $this->canRemoveField($templateField)) {
            throw new DomainException('A template field with recorded measurements cannot be removed.');
        }

        $templateField->delete();
    }

    /**
     * Moves a field one place up (-1) or down (1) in its template, renumbering positions from 1.
     */
    public function moveField(MeasurementTemplateField $templateField, int $direction): void
    {
        $orderedIds = MeasurementTemplateField::query()
            ->where('measurement_template_id', $templateField->measurement_template_id)
            ->orderBy('position')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $currentIndex = array_search($templateField->id, $orderedIds, true);

        if (! is_int($currentIndex)) {
            return;
        }

        $targetIndex = $currentIndex + ($direction < 0 ? -1 : 1);

        if (! isset($orderedIds[$targetIndex])) {
            return;
        }

        [$orderedIds[$currentIndex], $orderedIds[$targetIndex]] = [$orderedIds[$targetIndex], $orderedIds[$currentIndex]];

        DB::transaction(function () use ($orderedIds): void {
            foreach ($orderedIds as $index => $id) {
                MeasurementTemplateField::query()->whereKey($id)->update(['position' => $index + 1]);
            }
        });
    }
}
