<?php

namespace App\Services;

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\OrderItem;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Records the measurements taken for an order item, using the template linked to the product's category.
 */
class MeasurementService
{
    /**
     * The template new measurements are taken with: the active template linked to the item's product category.
     */
    public function templateFor(OrderItem $orderItem): ?MeasurementTemplate
    {
        $template = $orderItem->product->category->measurementTemplate;

        return $template?->is_active ? $template : null;
    }

    /**
     * New measurements can be taken while the product's category has an active template
     * and the item has fewer measurement sets than its quantity.
     */
    public function canCapture(OrderItem $orderItem): bool
    {
        return $this->templateFor($orderItem) !== null && ! $this->hasAllSets($orderItem);
    }

    /**
     * Whether the item shows a measurements area: it already has sets, or new ones can be taken with its category's template.
     * Uses a loaded `measurement_sets_count` when present.
     */
    public function showsMeasurements(OrderItem $orderItem): bool
    {
        $setCount = $orderItem->measurement_sets_count ?? $orderItem->measurementSets()->count();

        return $setCount > 0 || $this->templateFor($orderItem) !== null;
    }

    /**
     * A one-line summary of a set's recorded values in template order, e.g. "Bust 88 cm · Waist 70 cm · Halter neck: Yes".
     */
    public function summarise(MeasurementSet $measurementSet): string
    {
        $recorded = $measurementSet->values->keyBy('measurement_template_field_id');

        return $measurementSet->template->templateFields
            ->filter(fn (MeasurementTemplateField $templateField): bool => $recorded->has($templateField->id))
            ->map(function (MeasurementTemplateField $templateField) use ($recorded): string {
                $measurementValue = $recorded[$templateField->id];
                $label = $templateField->label ?? $templateField->field->name;

                return $templateField->field->input_type === MeasurementInputType::Boolean
                    ? $label.': '.($measurementValue->value === '1' ? __('Yes') : __('No'))
                    : trim($label.' '.$measurementValue->value.' '.$measurementValue->unit?->value);
            })
            ->implode(' · ');
    }

    /**
     * The starting form values for a new set: yes/no fields unticked, everything else blank. Keyed by template field id.
     *
     * @param  Collection<int, MeasurementTemplateField>  $templateFields
     * @return array<int, string|bool|null>
     */
    public function defaultValues(Collection $templateFields): array
    {
        return $templateFields->mapWithKeys(fn (MeasurementTemplateField $templateField): array => [
            $templateField->id => $templateField->field->input_type === MeasurementInputType::Boolean ? false : null,
        ])->all();
    }

    /**
     * The form values of a recorded set, keyed by template field id; fields without a recorded value start at their default.
     *
     * @param  Collection<int, MeasurementTemplateField>  $templateFields
     * @return array<int, string|bool|null>
     */
    public function formValues(MeasurementSet $measurementSet, Collection $templateFields): array
    {
        $recorded = $measurementSet->values->pluck('value', 'measurement_template_field_id');
        $values = $this->defaultValues($templateFields);

        foreach ($templateFields as $templateField) {
            if ($recorded->has($templateField->id)) {
                $values[$templateField->id] = $templateField->field->input_type === MeasurementInputType::Boolean
                    ? $recorded[$templateField->id] === '1'
                    : $recorded[$templateField->id];
            }
        }

        return $values;
    }

    /**
     * Template fields grouped under their section label, sections in body order (upper body first).
     *
     * @param  Collection<int, MeasurementTemplateField>  $templateFields
     * @return array<string, Collection<int, MeasurementTemplateField>>
     */
    public function groupBySection(Collection $templateFields): array
    {
        $sections = [];

        foreach (MeasurementSection::cases() as $section) {
            $fields = $templateFields->filter(fn (MeasurementTemplateField $templateField): bool => $templateField->field->section === $section);

            if ($fields->isNotEmpty()) {
                $sections[$section->label()] = $fields;
            }
        }

        return $sections;
    }

    /**
     * Why a new measurement set cannot be taken for the item, or null when it can.
     */
    public function newSetBlockedReason(OrderItem $orderItem): ?string
    {
        if ($this->templateFor($orderItem) === null) {
            return __('This product\'s category has no measurement template.');
        }

        if ($this->hasAllSets($orderItem)) {
            return trans_choice('This item has a quantity of :count, so only :count measurement set can be taken.|This item has a quantity of :count, so only :count measurement sets can be taken.', $orderItem->quantity);
        }

        return null;
    }

    /**
     * One measurement set is allowed per unit ordered, e.g. four bridesmaid dresses allow four sets.
     */
    public function hasAllSets(OrderItem $orderItem): bool
    {
        return $orderItem->measurementSets()->count() >= $orderItem->quantity;
    }

    /**
     * Validation rules for each template field's value, keyed as "values.{templateFieldId}".
     *
     * @param  Collection<int, MeasurementTemplateField>  $templateFields
     * @return array<string, list<mixed>>
     */
    public function valueRules(Collection $templateFields): array
    {
        $rules = [];

        foreach ($templateFields as $templateField) {
            $presence = $templateField->is_required ? 'required' : 'nullable';

            $rules["values.{$templateField->id}"] = match ($templateField->field->input_type) {
                MeasurementInputType::Number => [$presence, 'numeric', 'min:0', 'max:9999'],
                MeasurementInputType::Text => [$presence, 'string', 'max:255'],
                MeasurementInputType::Select => [$presence, Rule::in($templateField->field->options ?? [])],
                MeasurementInputType::Boolean => ['nullable', 'boolean'],
            };
        }

        return $rules;
    }

    /**
     * Creates a measurement set with the item's current template, or updates an existing set against the template it was taken with.
     * Blank values are not stored, so clearing a value removes it.
     *
     * @param  array{measured_for: string|null, taken_at: CarbonInterface, notes: string|null}  $details
     * @param  array<int|string, mixed>  $values  keyed by template field id
     *
     * @throws DomainException when a new set is started for an item whose category has no active template,
     *                         or that already has one set per unit ordered.
     */
    public function save(OrderItem $orderItem, ?MeasurementSet $measurementSet, array $details, array $values): MeasurementSet
    {
        if ($measurementSet === null) {
            $template = $this->templateFor($orderItem)
                ?? throw new DomainException('Measurements can only be taken for products whose category has an active measurement template.');

            $measurementSet = new MeasurementSet([
                'order_item_id' => $orderItem->id,
                'measurement_template_id' => $template->id,
                'measurement_template_version' => $template->version,
            ]);
            $measurementSet->setRelation('template', $template);
        }

        $measurementSet->fill([
            'measured_for' => $details['measured_for'] ?: null,
            'taken_at' => $details['taken_at'],
            'notes' => $details['notes'] ?: null,
        ]);

        $templateFields = $measurementSet->template->templateFields()->with('field')->get();

        DB::transaction(function () use ($orderItem, $measurementSet, $templateFields, $values): void {
            if (! $measurementSet->exists && $this->hasAllSets(OrderItem::query()->lockForUpdate()->findOrFail($orderItem->id))) {
                throw new DomainException('An order item cannot have more measurement sets than its quantity.');
            }

            $measurementSet->save();

            foreach ($templateFields as $templateField) {
                $value = $this->normalise($templateField, $values[$templateField->id] ?? null);

                if ($value === null) {
                    $measurementSet->values()->where('measurement_template_field_id', $templateField->id)->delete();

                    continue;
                }

                $measurementSet->values()->updateOrCreate(
                    ['measurement_template_field_id' => $templateField->id],
                    ['value' => $value, 'unit' => $this->unitFor($templateField)],
                );
            }
        });

        return $measurementSet;
    }

    /**
     * Removes a measurement set and its values.
     */
    public function delete(MeasurementSet $measurementSet): void
    {
        $measurementSet->delete();
    }

    private function normalise(MeasurementTemplateField $templateField, mixed $value): ?string
    {
        if ($templateField->field->input_type === MeasurementInputType::Boolean) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * The unit a number field is measured in: the template's own unit, else the field's default. Other fields have none.
     * Number values record it when saved, so later changes to the template don't alter their meaning.
     */
    public function unitFor(MeasurementTemplateField $templateField): ?MeasurementUnit
    {
        if ($templateField->field->input_type !== MeasurementInputType::Number) {
            return null;
        }

        return $templateField->unit ?? $templateField->field->default_unit;
    }
}
