<?php

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplateField;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\MeasurementService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The slide-over panel on the order page for taking or editing one set of measurements for an order item.
 */
new class extends Component {
    public Order $order;

    public ?int $orderItemId = null;

    public ?int $editingSetId = null;

    public string $measuredFor = '';

    public string $takenAt = '';

    public string $notes = '';

    /**
     * The value entered for each template field, keyed by template field id.
     *
     * @var array<int, string|bool|null>
     */
    public array $values = [];

    #[Computed]
    public function orderItem(): ?OrderItem
    {
        return $this->orderItemId
            ? $this->order->items()
                ->with(['product.coverImage.media', 'product.category.measurementTemplate'])
                ->withCount('measurementSets')
                ->findOrFail($this->orderItemId)
            : null;
    }

    /**
     * The fields shown in the form: those of the set being edited, or of the item's current template for a new set.
     *
     * @return Collection<int, MeasurementTemplateField>
     */
    #[Computed]
    public function formFields(): Collection
    {
        if (! $this->orderItem) {
            return new Collection;
        }

        $template = $this->editingSetId
            ? $this->findSet($this->editingSetId)->template
            : app(MeasurementService::class)->templateFor($this->orderItem);

        return $template?->templateFields()->with('field')->get() ?? new Collection;
    }

    /**
     * The form's fields grouped under their section, in body order.
     *
     * @return array<string, Collection<int, MeasurementTemplateField>>
     */
    #[Computed]
    public function formSections(): array
    {
        $sections = [];

        foreach (MeasurementSection::cases() as $section) {
            $fields = $this->formFields->filter(fn (MeasurementTemplateField $templateField): bool => $templateField->field->section === $section);

            if ($fields->isNotEmpty()) {
                $sections[$section->label()] = $fields;
            }
        }

        return $sections;
    }

    /**
     * Opens the panel for a new set on the item, or for editing one of its sets.
     */
    #[On('open-measurement-form')]
    public function open(int $orderItemId, ?int $setId = null): void
    {
        $this->resetForm();
        $this->orderItemId = $orderItemId;

        if ($setId === null) {
            if ($blockedReason = app(MeasurementService::class)->newSetBlockedReason($this->orderItem)) {
                $this->resetForm();
                $this->dispatch('toast', message: $blockedReason, variant: 'danger');

                return;
            }

            $this->takenAt = now()->toDateString();
            $this->values = $this->defaultValues();
        } else {
            $this->fillFromSet($this->findSet($setId));
        }

        $this->dispatch('open-modal', name: 'measurement-set-form');
    }

    public function save(MeasurementService $measurementService): void
    {
        $orderItem = $this->orderItem;

        if (! $orderItem) {
            return;
        }

        $measurementSet = $this->editingSetId ? $this->findSet($this->editingSetId) : null;

        if ($measurementSet === null && ($blockedReason = $measurementService->newSetBlockedReason($orderItem))) {
            $this->dispatch('toast', message: $blockedReason, variant: 'danger');

            return;
        }

        $fieldNames = $this->formFields->mapWithKeys(fn (MeasurementTemplateField $templateField): array => [
            "values.{$templateField->id}" => $templateField->label ?? $templateField->field->name,
        ])->all();

        $validated = $this->validate([
            'measuredFor' => ['nullable', 'string', 'max:50'],
            'takenAt' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            ...$measurementService->valueRules($this->formFields),
        ], attributes: [
            'measuredFor' => __('measured for'),
            'takenAt' => __('date taken'),
            ...$fieldNames,
        ]);

        $measurementService->save(
            $orderItem,
            $measurementSet,
            [
                'measured_for' => trim($validated['measuredFor'] ?? ''),
                'taken_at' => CarbonImmutable::parse($validated['takenAt']),
                'notes' => trim($validated['notes'] ?? ''),
            ],
            $validated['values'] ?? [],
        );

        $this->resetForm();
        $this->dispatch('close-modal', name: 'measurement-set-form');
        $this->dispatch('measurements-updated');
        $this->dispatch('toast', message: $measurementSet ? __('Measurements updated.') : __('Measurements saved.'), variant: 'success');
    }

    private function fillFromSet(MeasurementSet $measurementSet): void
    {
        $this->editingSetId = $measurementSet->id;
        $this->measuredFor = $measurementSet->measured_for ?? '';
        $this->takenAt = ($measurementSet->taken_at ?? $measurementSet->created_at)->toDateString();
        $this->notes = $measurementSet->notes ?? '';

        $recorded = $measurementSet->values->pluck('value', 'measurement_template_field_id');
        $this->values = $this->defaultValues();

        foreach ($this->formFields as $templateField) {
            if ($recorded->has($templateField->id)) {
                $this->values[$templateField->id] = $templateField->field->input_type === MeasurementInputType::Boolean
                    ? $recorded[$templateField->id] === '1'
                    : $recorded[$templateField->id];
            }
        }
    }

    private function findSet(int $setId): MeasurementSet
    {
        return MeasurementSet::query()
            ->where('order_item_id', $this->orderItemId)
            ->with(['template', 'values'])
            ->findOrFail($setId);
    }

    /**
     * Yes/no fields start unticked; everything else starts blank.
     *
     * @return array<int, string|bool|null>
     */
    private function defaultValues(): array
    {
        return $this->formFields->mapWithKeys(fn (MeasurementTemplateField $templateField): array => [
            $templateField->id => $templateField->field->input_type === MeasurementInputType::Boolean ? false : null,
        ])->all();
    }

    private function resetForm(): void
    {
        $this->reset('orderItemId', 'editingSetId', 'measuredFor', 'takenAt', 'notes', 'values');
        unset($this->orderItem, $this->formFields, $this->formSections);
        $this->resetValidation();
    }
};
?>

<div>
    <x-admin.drawer name="measurement-set-form" max-width="lg" :title="$editingSetId ? __('Edit measurements') : __('Take measurements')" :description="$this->orderItem ? __('Order #:id', ['id' => $order->id]) : null">
        @if ($orderItem = $this->orderItem)
            <form wire:submit="save" id="measurement-set-form" class="flex flex-col gap-6">
                <div class="flex items-center gap-4 rounded-xl bg-stone-50 p-4 ring-1 ring-stone-200/70">
                    <x-admin.product-thumbnail :product="$orderItem->product" size="lg" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold text-stone-900">{{ $orderItem->product->name }}</p>
                        <p class="text-sm text-stone-500">{{ $orderItem->product->category->name }} · {{ __('Product #:id', ['id' => $orderItem->product_id]) }}</p>
                        <p class="mt-1 text-xs text-stone-500">
                            {{ $orderItem->type->label() }} · {{ __('Qty') }} {{ $orderItem->quantity }}
                            · {{ __(':taken of :quantity measured', ['taken' => $orderItem->measurement_sets_count, 'quantity' => $orderItem->quantity]) }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.field :label="__('Measured for')" for="measurement-set-measured-for" name="measuredFor">
                        <x-admin.input id="measurement-set-measured-for" wire:model="measuredFor" maxlength="50" :placeholder="__('e.g. Bride')" />
                    </x-admin.field>

                    <x-admin.field :label="__('Date taken')" for="measurement-set-taken-at" name="takenAt" required>
                        <x-admin.input id="measurement-set-taken-at" type="date" wire:model="takenAt" :max="now()->toDateString()" />
                    </x-admin.field>
                </div>

                @foreach ($this->formSections as $sectionLabel => $sectionFields)
                    <fieldset wire:key="measurement-section-{{ Str::slug($sectionLabel) }}">
                        <legend class="mb-3 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ $sectionLabel }}</legend>

                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($sectionFields as $templateField)
                                @php($field = $templateField->field)
                                @php($inputId = 'measurement-value-'.$templateField->id)
                                @php($unit = $templateField->unit ?? $field->default_unit)
                                @php($fieldLabel = ($templateField->label ?? $field->name).($field->input_type === MeasurementInputType::Number && $unit ? ' ('.$unit->value.')' : ''))

                                <div wire:key="measurement-value-{{ $templateField->id }}">
                                    @if ($field->input_type === MeasurementInputType::Boolean)
                                        <x-admin.field name="values.{{ $templateField->id }}" class="sm:pt-6">
                                            <x-admin.checkbox id="{{ $inputId }}" wire:model="values.{{ $templateField->id }}" :label="$fieldLabel" :description="$field->description" />
                                        </x-admin.field>
                                    @else
                                        <x-admin.field :label="$fieldLabel" :for="$inputId" name="values.{{ $templateField->id }}" :hint="$field->description" :required="$templateField->is_required">
                                            @if ($field->input_type === MeasurementInputType::Number)
                                                <x-admin.input :id="$inputId" type="number" step="0.1" min="0" inputmode="decimal" wire:model="values.{{ $templateField->id }}" />
                                            @elseif ($field->input_type === MeasurementInputType::Select)
                                                <x-admin.select :id="$inputId" wire:model="values.{{ $templateField->id }}" :options="array_combine($field->options ?? [], $field->options ?? [])" :placeholder="__('Choose…')" />
                                            @else
                                                <x-admin.input :id="$inputId" wire:model="values.{{ $templateField->id }}" />
                                            @endif
                                        </x-admin.field>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach

                <x-admin.field :label="__('Notes')" for="measurement-set-notes" name="notes">
                    <x-admin.textarea id="measurement-set-notes" wire:model="notes" rows="3" />
                </x-admin.field>
            </form>
        @endif

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="measurement-set-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingSetId ? __('Save changes') : __('Save measurements') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.drawer>
</div>
