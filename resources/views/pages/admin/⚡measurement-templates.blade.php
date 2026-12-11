<?php

use App\Models\MeasurementTemplate;
use App\Services\MeasurementTemplateService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Measurement templates')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?int $editingTemplateId = null;

    public string $name = '';

    public string $description = '';

    public bool $isActive = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, MeasurementTemplate>
     */
    #[Computed]
    public function templates(): LengthAwarePaginator
    {
        return MeasurementTemplate::query()
            ->withCount('templateFields')
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->orderBy('name')
            ->paginate(15);
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'measurement-template-form');
    }

    public function edit(int $templateId): void
    {
        $template = MeasurementTemplate::query()->findOrFail($templateId);

        $this->resetValidation();
        $this->editingTemplateId = $template->id;
        $this->name = $template->name;
        $this->description = $template->description ?? '';
        $this->isActive = $template->is_active;

        $this->dispatch('open-modal', name: 'measurement-template-form');
    }

    public function save(MeasurementTemplateService $templateService): void
    {
        $this->name = trim($this->name);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('measurement_templates', 'name')->ignore($this->editingTemplateId)->withoutTrashed()],
            'description' => ['nullable', 'string', 'max:1000'],
            'isActive' => ['boolean'],
        ]);

        $isNewTemplate = $this->editingTemplateId === null;

        $template = $templateService->save(
            $isNewTemplate ? null : MeasurementTemplate::query()->findOrFail($this->editingTemplateId),
            [
                'name' => $validated['name'],
                'description' => trim($validated['description'] ?? ''),
                'is_active' => $validated['isActive'],
            ],
        );

        $this->resetForm();
        $this->dispatch('close-modal', name: 'measurement-template-form');

        if ($isNewTemplate) {
            $this->redirectRoute('admin.measurement-templates.show', $template, navigate: true);

            return;
        }

        $this->dispatch('toast', message: __('Measurement template updated.'), variant: 'success');
    }

    public function delete(int $templateId, MeasurementTemplateService $templateService): void
    {
        $templateService->delete(MeasurementTemplate::query()->findOrFail($templateId));

        $this->dispatch('toast', message: __('Measurement template deleted.'), variant: 'success');
    }

    private function resetForm(): void
    {
        $this->reset('editingTemplateId', 'name', 'description', 'isActive');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Measurement templates')" :description="__('The sets of measurements to take for each kind of garment.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Measurement templates') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="sliders" :href="route('admin.measurement-fields')" wire:navigate>{{ __('Manage fields') }}</x-admin.button>
        <x-admin.button icon="plus" wire:click="create">{{ __('Add template') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="p-5">
            <div class="w-full sm:max-w-xs">
                <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search templates…')" :aria-label="__('Search measurement templates')" />
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->templates->isEmpty())
                <x-admin.empty-state icon="file-text" :title="__('No measurement templates found')" :description="__('Add a template such as Wedding gown or Groom suit, then choose the measurements it needs.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add template') }}</x-admin.button>
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading>{{ __('Template') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                        <x-admin.table.heading align="right">{{ __('Fields') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->templates as $measurementTemplate)
                        <x-admin.table.row wire:key="measurement-template-{{ $measurementTemplate->id }}">
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-linear-to-br from-brand-50 to-brand-100 text-brand-600 ring-1 ring-brand-200/60">
                                        <x-admin.icon name="file-text" class="size-[1.125rem]" />
                                    </span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.measurement-templates.show', $measurementTemplate) }}" wire:navigate class="block truncate font-medium text-stone-900 hover:text-brand-600 hover:underline">{{ $measurementTemplate->name }}</a>
                                        @if ($measurementTemplate->description)
                                            <p class="truncate text-xs text-stone-500">{{ $measurementTemplate->description }}</p>
                                        @endif
                                    </div>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                <x-admin.badge :variant="$measurementTemplate->is_active ? 'success' : 'neutral'" dot>{{ $measurementTemplate->is_active ? __('Active') : __('Inactive') }}</x-admin.badge>
                            </x-admin.table.cell>
                            <x-admin.table.cell align="right" class="tabular-nums">{{ Number::format($measurementTemplate->template_fields_count) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $measurementTemplate->id }})" :aria-label="__('Edit :name', ['name' => $measurementTemplate->name])" />
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $measurementTemplate->id }})" wire:confirm="{{ __('Delete :name? Measurements already taken with it are kept.', ['name' => $measurementTemplate->name]) }}" :aria-label="__('Delete :name', ['name' => $measurementTemplate->name])" />
                                    <x-admin.button variant="ghost" size="sm" square icon="chevron-right" :href="route('admin.measurement-templates.show', $measurementTemplate)" wire:navigate :aria-label="__('View :name', ['name' => $measurementTemplate->name])" />
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->templates->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="measurement-template-form" :title="$editingTemplateId ? __('Edit template') : __('Add template')">
        <form wire:submit="save" id="measurement-template-form" class="grid gap-4">
            <x-admin.field :label="__('Name')" for="measurement-template-name" name="name" required>
                <x-admin.input id="measurement-template-name" wire:model="name" :placeholder="__('e.g. Wedding gown')" />
            </x-admin.field>

            <x-admin.field :label="__('Description')" for="measurement-template-description" name="description">
                <x-admin.textarea id="measurement-template-description" wire:model="description" rows="3" />
            </x-admin.field>

            <x-admin.toggle wire:model="isActive" :label="__('Active')" :description="__('Only active templates can be chosen when taking new measurements.')" />
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="measurement-template-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingTemplateId ? __('Save changes') : __('Add template') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
