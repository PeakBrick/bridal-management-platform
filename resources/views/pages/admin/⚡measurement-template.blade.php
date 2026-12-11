<?php

use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Services\MeasurementTemplateService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public MeasurementTemplate $template;

    public ?int $editingTemplateFieldId = null;

    public ?int $measurementFieldId = null;

    public string $label = '';

    public string $unit = '';

    public bool $isRequired = false;

    public function mount(MeasurementTemplate $template): void
    {
        $this->template = $template;
    }

    public function render(): mixed
    {
        return $this->view()->title($this->template->name);
    }

    /**
     * @return Collection<int, MeasurementTemplateField>
     */
    #[Computed]
    public function templateFields(): Collection
    {
        return $this->template->templateFields()->with('field')->orderBy('id')->get();
    }

    /**
     * Fields that can be picked in the form: every field not yet on the template, plus the one being edited.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function fieldOptions(): array
    {
        $usedFieldIds = $this->templateFields
            ->where('id', '!=', $this->editingTemplateFieldId)
            ->pluck('measurement_field_id');

        return MeasurementField::query()
            ->whereNotIn('id', $usedFieldIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'template-field-form');
    }

    public function edit(int $templateFieldId): void
    {
        $templateField = $this->findTemplateField($templateFieldId);

        $this->resetValidation();
        $this->editingTemplateFieldId = $templateField->id;
        $this->measurementFieldId = $templateField->measurement_field_id;
        $this->label = $templateField->label ?? '';
        $this->unit = $templateField->unit->value ?? '';
        $this->isRequired = $templateField->is_required;

        $this->dispatch('open-modal', name: 'template-field-form');
    }

    public function save(MeasurementTemplateService $templateService): void
    {
        $validated = $this->validate([
            'measurementFieldId' => [
                'required',
                'integer',
                Rule::exists('measurement_fields', 'id'),
                Rule::unique('measurement_template_fields', 'measurement_field_id')
                    ->where('measurement_template_id', $this->template->id)
                    ->ignore($this->editingTemplateFieldId),
            ],
            'label' => ['nullable', 'string', 'max:255'],
            'unit' => ['nullable', Rule::enum(MeasurementUnit::class)],
            'isRequired' => ['boolean'],
        ], [
            'measurementFieldId.unique' => __('This field is already on the template.'),
        ], ['measurementFieldId' => __('field')]);

        $templateService->saveField(
            $this->template,
            $this->editingTemplateFieldId ? $this->findTemplateField($this->editingTemplateFieldId) : null,
            [
                'measurement_field_id' => $validated['measurementFieldId'],
                'label' => trim($validated['label'] ?? ''),
                'unit' => MeasurementUnit::tryFrom($validated['unit'] ?? ''),
                'is_required' => $validated['isRequired'],
            ],
        );

        $message = $this->editingTemplateFieldId ? __('Field updated.') : __('Field added to template.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'template-field-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function moveUp(int $templateFieldId, MeasurementTemplateService $templateService): void
    {
        $templateService->moveField($this->findTemplateField($templateFieldId), -1);
    }

    public function moveDown(int $templateFieldId, MeasurementTemplateService $templateService): void
    {
        $templateService->moveField($this->findTemplateField($templateFieldId), 1);
    }

    public function remove(int $templateFieldId, MeasurementTemplateService $templateService): void
    {
        $templateField = $this->findTemplateField($templateFieldId);

        if (! $templateService->canRemoveField($templateField)) {
            $this->dispatch('toast', message: __('Measurements have already been recorded for this field, so it cannot be removed.'), variant: 'danger');

            return;
        }

        $templateService->removeField($templateField);

        $this->dispatch('toast', message: __('Field removed from template.'), variant: 'success');
    }

    private function findTemplateField(int $templateFieldId): MeasurementTemplateField
    {
        return $this->template->templateFields()->findOrFail($templateFieldId);
    }

    private function resetForm(): void
    {
        $this->reset('editingTemplateFieldId', 'measurementFieldId', 'label', 'unit', 'isRequired');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="$template->name" :description="$template->description">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Measurement templates') => route('admin.measurement-templates'), $template->name => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="chevron-left" :href="route('admin.measurement-templates')" wire:navigate>{{ __('All templates') }}</x-admin.button>
        <x-admin.button icon="plus" wire:click="create">{{ __('Add field') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($this->templateFields->isEmpty())
            <x-admin.empty-state icon="sliders" :title="__('No fields yet')" :description="__('Choose the measurements to take with this template.')">
                <x-admin.button icon="plus" wire:click="create">{{ __('Add field') }}</x-admin.button>
            </x-admin.empty-state>
        @else
            <x-admin.table>
                <x-slot:head>
                    <x-admin.table.heading>{{ __('Field') }}</x-admin.table.heading>
                    <x-admin.table.heading>{{ __('Section') }}</x-admin.table.heading>
                    <x-admin.table.heading>{{ __('Unit') }}</x-admin.table.heading>
                    <x-admin.table.heading>{{ __('Required') }}</x-admin.table.heading>
                    <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                </x-slot:head>

                @foreach ($this->templateFields as $templateField)
                    @php($fieldLabel = $templateField->label ?? $templateField->field->name)
                    <x-admin.table.row wire:key="template-field-{{ $templateField->id }}">
                        <x-admin.table.cell>
                            <p class="font-medium text-stone-900">{{ $fieldLabel }}</p>
                            <p class="font-mono text-xs text-stone-500">{{ $templateField->field->key }}</p>
                        </x-admin.table.cell>
                        <x-admin.table.cell>{{ $templateField->field->section->label() }}</x-admin.table.cell>
                        <x-admin.table.cell>{{ ($templateField->unit ?? $templateField->field->default_unit)?->label() ?? '—' }}</x-admin.table.cell>
                        <x-admin.table.cell>
                            @if ($templateField->is_required)
                                <x-admin.badge variant="brand">{{ __('Required') }}</x-admin.badge>
                            @else
                                <span class="text-stone-400">{{ __('Optional') }}</span>
                            @endif
                        </x-admin.table.cell>
                        <x-admin.table.cell align="right">
                            <div class="flex justify-end gap-1">
                                <x-admin.button variant="ghost" size="sm" square icon="chevron-up" wire:click="moveUp({{ $templateField->id }})" :disabled="$loop->first" :aria-label="__('Move :name up', ['name' => $fieldLabel])" />
                                <x-admin.button variant="ghost" size="sm" square icon="chevron-down" wire:click="moveDown({{ $templateField->id }})" :disabled="$loop->last" :aria-label="__('Move :name down', ['name' => $fieldLabel])" />
                                <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $templateField->id }})" :aria-label="__('Edit :name', ['name' => $fieldLabel])" />
                                <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="remove({{ $templateField->id }})" wire:confirm="{{ __('Remove :name from this template?', ['name' => $fieldLabel]) }}" :aria-label="__('Remove :name', ['name' => $fieldLabel])" />
                            </div>
                        </x-admin.table.cell>
                    </x-admin.table.row>
                @endforeach
            </x-admin.table>
        @endif
    </x-admin.card>

    <x-admin.modal name="template-field-form" :title="$editingTemplateFieldId ? __('Edit template field') : __('Add field to template')">
        <form wire:submit="save" id="template-field-form" class="grid gap-4">
            <x-admin.field :label="__('Measurement')" for="template-field-measurement" name="measurementFieldId" :hint="$editingTemplateFieldId ? __('The measurement cannot be changed once added. Remove it and add another instead.') : null" required>
                @if ($this->fieldOptions === [])
                    <p class="text-sm text-stone-500">
                        {{ __('Every measurement field is already on this template.') }}
                        <a href="{{ route('admin.measurement-fields') }}" wire:navigate class="font-medium text-brand-600 hover:underline">{{ __('Add a new field') }}</a>
                    </p>
                @else
                    <x-admin.select id="template-field-measurement" wire:model="measurementFieldId" :options="$this->fieldOptions" :placeholder="__('Choose a measurement…')" :disabled="$editingTemplateFieldId !== null" />
                @endif
            </x-admin.field>

            <x-admin.field :label="__('Label')" for="template-field-label" name="label" :hint="__('Optional. Shown instead of the field name on this template.')">
                <x-admin.input id="template-field-label" wire:model="label" />
            </x-admin.field>

            <x-admin.field :label="__('Unit')" for="template-field-unit" name="unit" :hint="__('Leave as the field default unless this template measures differently.')">
                <x-admin.select id="template-field-unit" wire:model="unit" :options="MeasurementUnit::options()" :placeholder="__('Field default')" />
            </x-admin.field>

            <x-admin.checkbox wire:model="isRequired" :label="__('Required')" :description="__('Measurements cannot be saved without this field.')" />
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="template-field-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingTemplateFieldId ? __('Save changes') : __('Add field') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
