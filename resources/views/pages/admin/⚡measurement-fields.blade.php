<?php

use App\Enums\MeasurementInputType;
use App\Enums\MeasurementSection;
use App\Enums\MeasurementUnit;
use App\Models\MeasurementField;
use App\Services\MeasurementFieldService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Measurement fields')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?int $editingFieldId = null;

    public string $name = '';

    public string $key = '';

    public string $description = '';

    public string $section = '';

    public string $inputType = 'number';

    public string $defaultUnit = '';

    public string $options = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, MeasurementField>
     */
    #[Computed]
    public function fields(): LengthAwarePaginator
    {
        return MeasurementField::query()
            ->withCount('templates')
            ->when($this->search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('key', 'like', "%{$this->search}%")))
            ->orderBy('name')
            ->paginate(15);
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'measurement-field-form');
    }

    public function edit(int $fieldId): void
    {
        $field = MeasurementField::query()->findOrFail($fieldId);

        $this->resetValidation();
        $this->editingFieldId = $field->id;
        $this->name = $field->name;
        $this->key = $field->key;
        $this->description = $field->description ?? '';
        $this->section = $field->section->value;
        $this->inputType = $field->input_type->value;
        $this->defaultUnit = $field->default_unit->value ?? '';
        $this->options = implode("\n", $field->options ?? []);

        $this->dispatch('open-modal', name: 'measurement-field-form');
    }

    public function save(MeasurementFieldService $fieldService): void
    {
        $this->name = trim($this->name);
        $this->key = $fieldService->keyFor(trim($this->key) !== '' ? $this->key : $this->name);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'key' => ['required', 'string', 'max:255', Rule::unique('measurement_fields', 'key')->ignore($this->editingFieldId)],
            'description' => ['nullable', 'string', 'max:1000'],
            'section' => ['required', Rule::enum(MeasurementSection::class)],
            'inputType' => ['required', Rule::enum(MeasurementInputType::class)],
            'defaultUnit' => ['nullable', Rule::enum(MeasurementUnit::class)],
            'options' => ['nullable', 'string', 'required_if:inputType,'.MeasurementInputType::Select->value],
        ], attributes: ['inputType' => __('input type'), 'defaultUnit' => __('default unit')]);

        $fieldService->save(
            $this->editingFieldId ? MeasurementField::query()->findOrFail($this->editingFieldId) : null,
            [
                'name' => $validated['name'],
                'key' => $validated['key'],
                'description' => trim($validated['description'] ?? ''),
                'section' => MeasurementSection::from($validated['section']),
                'input_type' => MeasurementInputType::from($validated['inputType']),
                'default_unit' => MeasurementUnit::tryFrom($validated['defaultUnit'] ?? ''),
                'options' => $fieldService->parseOptions($validated['options'] ?? ''),
            ],
        );

        $message = $this->editingFieldId ? __('Measurement field updated.') : __('Measurement field added.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'measurement-field-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $fieldId, MeasurementFieldService $fieldService): void
    {
        $field = MeasurementField::query()->findOrFail($fieldId);

        if (! $fieldService->canDelete($field)) {
            $this->dispatch('toast', message: __('This field is used by a template. Remove it from those templates first.'), variant: 'danger');

            return;
        }

        $fieldService->delete($field);

        $this->dispatch('toast', message: __('Measurement field deleted.'), variant: 'success');
    }

    private function resetForm(): void
    {
        $this->reset('editingFieldId', 'name', 'key', 'description', 'section', 'inputType', 'defaultUnit', 'options');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Measurement fields')" :description="__('The individual measurements your templates can ask for.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Measurement templates') => route('admin.measurement-templates'), __('Fields') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('Add field') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="p-5">
            <div class="w-full sm:max-w-xs">
                <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search fields…')" :aria-label="__('Search measurement fields')" />
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->fields->isEmpty())
                <x-admin.empty-state icon="sliders" :title="__('No measurement fields found')" :description="__('Add measurements such as Bust, Waist or Hips to start building templates.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add field') }}</x-admin.button>
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading>{{ __('Field') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Section') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Input') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Default unit') }}</x-admin.table.heading>
                        <x-admin.table.heading align="right">{{ __('Templates') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->fields as $measurementField)
                        <x-admin.table.row wire:key="measurement-field-{{ $measurementField->id }}">
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-linear-to-br from-brand-50 to-brand-100 text-brand-600 ring-1 ring-brand-200/60">
                                        <x-admin.icon name="sliders" class="size-[1.125rem]" />
                                    </span>
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-stone-900">{{ $measurementField->name }}</p>
                                        <p class="truncate font-mono text-xs text-stone-500">{{ $measurementField->key }}</p>
                                    </div>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>{{ $measurementField->section->label() }}</x-admin.table.cell>
                            <x-admin.table.cell>
                                <x-admin.badge>{{ $measurementField->input_type->label() }}</x-admin.badge>
                            </x-admin.table.cell>
                            <x-admin.table.cell>{{ $measurementField->default_unit?->label() ?? '—' }}</x-admin.table.cell>
                            <x-admin.table.cell align="right" class="tabular-nums">{{ Number::format($measurementField->templates_count) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $measurementField->id }})" :aria-label="__('Edit :name', ['name' => $measurementField->name])" />
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $measurementField->id }})" wire:confirm="{{ __('Delete :name?', ['name' => $measurementField->name]) }}" :aria-label="__('Delete :name', ['name' => $measurementField->name])" />
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->fields->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="measurement-field-form" :title="$editingFieldId ? __('Edit measurement field') : __('Add measurement field')">
        <form wire:submit="save" id="measurement-field-form" class="grid gap-4">
            <x-admin.field :label="__('Name')" for="measurement-field-name" name="name" required>
                <x-admin.input id="measurement-field-name" wire:model="name" :placeholder="__('e.g. Shoulder to hem')" />
            </x-admin.field>

            <x-admin.field :label="__('Key')" for="measurement-field-key" name="key" :hint="__('Used to identify the field in reports. Leave blank to create it from the name.')">
                <x-admin.input id="measurement-field-key" wire:model="key" :placeholder="__('e.g. shoulder_to_hem')" class="font-mono" />
            </x-admin.field>

            <x-admin.field :label="__('Section')" for="measurement-field-section" name="section" :hint="__('Groups related measurements together on templates.')" required>
                <x-admin.select id="measurement-field-section" wire:model="section" :options="MeasurementSection::options()" :placeholder="__('Choose a section…')" />
            </x-admin.field>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-admin.field :label="__('Input type')" for="measurement-field-input-type" name="inputType" required>
                    <x-admin.select id="measurement-field-input-type" wire:model.live="inputType" :options="MeasurementInputType::options()" />
                </x-admin.field>

                <x-admin.field :label="__('Default unit')" for="measurement-field-default-unit" name="defaultUnit">
                    <x-admin.select id="measurement-field-default-unit" wire:model="defaultUnit" :options="MeasurementUnit::options()" :placeholder="__('No unit')" />
                </x-admin.field>
            </div>

            @if ($inputType === MeasurementInputType::Select->value)
                <x-admin.field :label="__('Options')" for="measurement-field-options" name="options" :hint="__('One option per line.')" required>
                    <x-admin.textarea id="measurement-field-options" wire:model="options" :placeholder="__('e.g. Sweetheart')" />
                </x-admin.field>
            @endif

            <x-admin.field :label="__('Description')" for="measurement-field-description" name="description" :hint="__('How to take this measurement.')">
                <x-admin.textarea id="measurement-field-description" wire:model="description" rows="3" />
            </x-admin.field>
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="measurement-field-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingFieldId ? __('Save changes') : __('Add field') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
