<?php

use App\Models\MeasurementTemplate;
use App\Models\ProductCategory;
use App\Services\ProductCategoryService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Product categories')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public ?int $editingCategoryId = null;

    public string $name = '';

    public ?int $measurementTemplateId = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, ProductCategory>
     */
    #[Computed]
    public function categories(): LengthAwarePaginator
    {
        return ProductCategory::query()
            ->with('measurementTemplate')
            ->withCount('products')
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->orderBy('name')
            ->paginate(15);
    }

    /**
     * Active templates, plus the one already linked to the category being edited even if it has since been deactivated.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function templateOptions(): array
    {
        $linkedTemplateId = $this->linkedTemplateId();

        return MeasurementTemplate::query()
            ->where(fn ($query) => $query->where('is_active', true)->when($linkedTemplateId, fn ($query) => $query->orWhere('id', $linkedTemplateId)))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'category-form');
    }

    public function edit(int $categoryId): void
    {
        $category = ProductCategory::query()->findOrFail($categoryId);

        $this->resetValidation();
        $this->editingCategoryId = $category->id;
        $this->name = $category->name;
        $this->measurementTemplateId = $category->measurement_template_id;

        $this->dispatch('open-modal', name: 'category-form');
    }

    public function save(ProductCategoryService $categoryService): void
    {
        $this->name = trim($this->name);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('product_categories', 'name')->ignore($this->editingCategoryId)],
            'measurementTemplateId' => [
                'nullable',
                'integer',
                Rule::exists('measurement_templates', 'id')
                    ->withoutTrashed()
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $this->linkedTemplateId())),
            ],
        ], attributes: ['measurementTemplateId' => __('measurement template')]);

        $categoryService->save(
            $this->editingCategoryId ? ProductCategory::query()->findOrFail($this->editingCategoryId) : null,
            $validated['name'],
            $validated['measurementTemplateId'],
        );

        $message = $this->editingCategoryId ? __('Category updated.') : __('Category added.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'category-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $categoryId, ProductCategoryService $categoryService): void
    {
        $category = ProductCategory::query()->findOrFail($categoryId);

        if (! $categoryService->canDelete($category)) {
            $this->dispatch('toast', message: __('This category still has products. Move them to another category first.'), variant: 'danger');

            return;
        }

        $categoryService->delete($category);

        $this->dispatch('toast', message: __('Category deleted.'), variant: 'success');
    }

    private function linkedTemplateId(): ?int
    {
        return $this->editingCategoryId
            ? ProductCategory::query()->whereKey($this->editingCategoryId)->value('measurement_template_id')
            : null;
    }

    private function resetForm(): void
    {
        $this->reset('editingCategoryId', 'name', 'measurementTemplateId');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Product categories')" :description="__('Group your gowns, suits and accessories.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Products') => route('admin.products'), __('Categories') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('Add category') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="p-5">
            <div class="w-full sm:max-w-xs">
                <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search categories…')" :aria-label="__('Search categories')" />
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->categories->isEmpty())
                <x-admin.empty-state icon="package" :title="__('No categories found')" :description="__('Add a category such as Wedding gowns or Veils to start organising products.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add category') }}</x-admin.button>
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading>{{ __('Category') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Measurement template') }}</x-admin.table.heading>
                        <x-admin.table.heading align="right">{{ __('Products') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->categories as $productCategory)
                        <x-admin.table.row wire:key="product-category-{{ $productCategory->id }}">
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-linear-to-br from-brand-50 to-brand-100 text-brand-600 ring-1 ring-brand-200/60">
                                        <x-admin.icon name="package" class="size-[1.125rem]" />
                                    </span>
                                    <p class="truncate font-medium text-stone-900">{{ $productCategory->name }}</p>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>{{ $productCategory->measurementTemplate?->name ?? '—' }}</x-admin.table.cell>
                            <x-admin.table.cell align="right" class="tabular-nums">{{ Number::format($productCategory->products_count) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $productCategory->id }})" :aria-label="__('Edit :name', ['name' => $productCategory->name])" />
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $productCategory->id }})" wire:confirm="{{ __('Delete :name?', ['name' => $productCategory->name]) }}" :aria-label="__('Delete :name', ['name' => $productCategory->name])" />
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->categories->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="category-form" :title="$editingCategoryId ? __('Edit category') : __('Add category')">
        <form wire:submit="save" id="category-form" class="grid gap-4">
            <x-admin.field :label="__('Name')" for="category-name" name="name" required>
                <x-admin.input id="category-name" wire:model="name" :placeholder="__('e.g. Wedding gowns')" />
            </x-admin.field>

            <x-admin.field :label="__('Measurement template')" for="category-measurement-template" name="measurementTemplateId" :hint="__('Optional. The measurements to take for products in this category.')">
                <x-admin.select id="category-measurement-template" wire:model="measurementTemplateId" :options="$this->templateOptions" :placeholder="__('No template')" />
            </x-admin.field>
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="category-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingCategoryId ? __('Save changes') : __('Add category') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
