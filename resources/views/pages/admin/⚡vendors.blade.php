<?php

use App\Enums\VendorType;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Vendors')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: false)]
    public bool $activeOnly = false;

    public ?int $editingVendorId = null;

    public string $name = '';

    public string $vendorType = 'company';

    public string $taxNumber = '';

    public string $paymentDetails = '';

    public bool $isActive = true;

    public string $notes = '';

    /**
     * @var list<string>
     */
    public array $categoryIds = [];

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'activeOnly'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Vendor>
     */
    #[Computed]
    public function vendors(): LengthAwarePaginator
    {
        return Vendor::query()
            ->with('categories')
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->when($this->category !== '', fn ($query) => $query->whereRelation('categories', 'vendor_categories.id', $this->category))
            ->when($this->activeOnly, fn ($query) => $query->where('is_active', true))
            ->orderBy('name')
            ->paginate(12);
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function categories(): Collection
    {
        return VendorCategory::query()->orderBy('name')->pluck('name', 'id');
    }

    public function toggleActive(int $vendorId): void
    {
        $vendor = Vendor::query()->findOrFail($vendorId);
        $vendor->update(['is_active' => ! $vendor->is_active]);

        $this->dispatch('toast', message: $vendor->is_active ? __(':name activated.', ['name' => $vendor->name]) : __(':name deactivated.', ['name' => $vendor->name]), variant: 'success');
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'vendor-form');
    }

    public function edit(int $vendorId): void
    {
        $vendor = Vendor::query()->with('categories')->findOrFail($vendorId);

        $this->resetValidation();
        $this->editingVendorId = $vendor->id;
        $this->name = $vendor->name;
        $this->vendorType = $vendor->type->value;
        $this->taxNumber = $vendor->tax_number ?? '';
        $this->paymentDetails = $vendor->payment_details ?? '';
        $this->isActive = $vendor->is_active;
        $this->notes = $vendor->notes ?? '';
        $this->categoryIds = $vendor->categories->pluck('id')->map(fn (int $id): string => (string) $id)->all();

        $this->dispatch('open-modal', name: 'vendor-form');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'vendorType' => ['required', Rule::enum(VendorType::class)],
            'taxNumber' => ['nullable', 'string', 'max:50'],
            'paymentDetails' => ['nullable', 'string', 'max:255'],
            'isActive' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'categoryIds' => ['array'],
            'categoryIds.*' => [Rule::exists('vendor_categories', 'id')],
        ], attributes: [
            'vendorType' => __('type'),
            'taxNumber' => __('tax number'),
            'paymentDetails' => __('payment details'),
            'categoryIds.*' => __('category'),
        ]);

        DB::transaction(function () use ($validated): void {
            $vendor = Vendor::query()->updateOrCreate(['id' => $this->editingVendorId], [
                'name' => $validated['name'],
                'type' => $validated['vendorType'],
                'tax_number' => $validated['taxNumber'] ?: null,
                'payment_details' => $validated['paymentDetails'] ?: null,
                'is_active' => $validated['isActive'],
                'notes' => $validated['notes'] ?: null,
            ]);

            $vendor->categories()->sync($validated['categoryIds']);
        });

        $message = $this->editingVendorId ? __('Vendor updated.') : __('Vendor added.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'vendor-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $vendorId): void
    {
        Vendor::query()->findOrFail($vendorId)->delete();

        $this->dispatch('toast', message: __('Vendor deleted.'), variant: 'success');
    }

    private function resetForm(): void
    {
        $this->reset('editingVendorId', 'name', 'vendorType', 'taxNumber', 'paymentDetails', 'isActive', 'notes', 'categoryIds');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Vendors')" :description="__('Tailors, dry cleaners and suppliers you work with.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Vendors') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('Add vendor') }}</x-admin.button>
    </x-admin.page-header>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="w-full sm:max-w-xs">
            <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search vendors…')" :aria-label="__('Search vendors')" />
        </div>
        <div class="w-full sm:w-56">
            <x-admin.select wire:model.live="category" :options="$this->categories" :placeholder="__('All categories')" :aria-label="__('Filter by category')" />
        </div>
        <x-admin.toggle wire:model.live="activeOnly" :label="__('Active only')" class="sm:ml-auto" />
    </div>

    <div wire:loading.class="opacity-60" wire:target="search, category, activeOnly, gotoPage, nextPage, previousPage" class="transition-opacity">
        @if ($this->vendors->isEmpty())
            <x-admin.card>
                <x-admin.empty-state icon="truck" :title="__('No vendors found')" :description="__('Add the tailors and cleaners you work with to keep their details handy.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add vendor') }}</x-admin.button>
                </x-admin.empty-state>
            </x-admin.card>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($this->vendors as $vendor)
                    <article wire:key="vendor-{{ $vendor->id }}" @class(['flex flex-col rounded-2xl bg-white p-5 shadow-xs ring-1 ring-stone-200/60 transition hover:shadow-md', 'opacity-60' => ! $vendor->is_active])>
                        <div class="flex items-start gap-3">
                            <x-admin.avatar :name="$vendor->name" size="lg" />
                            <div class="min-w-0 flex-1">
                                <h3 class="truncate font-semibold text-stone-900">{{ $vendor->name }}</h3>
                                <p class="text-xs text-stone-500">{{ $vendor->type->label() }}@if ($vendor->tax_number) · {{ $vendor->tax_number }}@endif</p>
                            </div>

                            <x-admin.dropdown>
                                <x-slot:trigger>
                                    <x-admin.button variant="ghost" size="sm" square icon="ellipsis" :aria-label="__('Actions for :name', ['name' => $vendor->name])" />
                                </x-slot:trigger>

                                <x-admin.dropdown.item icon="pencil" wire:click="edit({{ $vendor->id }})">{{ __('Edit') }}</x-admin.dropdown.item>
                                <x-admin.dropdown.item :icon="$vendor->is_active ? 'x-circle' : 'check-circle'" wire:click="toggleActive({{ $vendor->id }})">{{ $vendor->is_active ? __('Deactivate') : __('Activate') }}</x-admin.dropdown.item>
                                <x-admin.dropdown.separator />
                                <x-admin.dropdown.item icon="trash" variant="danger" wire:click="delete({{ $vendor->id }})" wire:confirm="{{ __('Delete :name?', ['name' => $vendor->name]) }}">{{ __('Delete') }}</x-admin.dropdown.item>
                            </x-admin.dropdown>
                        </div>

                        @if ($vendor->notes)
                            <p class="mt-4 line-clamp-2 text-sm text-stone-600">{{ $vendor->notes }}</p>
                        @endif

                        <div class="mt-auto flex flex-wrap items-center gap-1.5 pt-4">
                            @unless ($vendor->is_active)
                                <x-admin.badge variant="neutral" dot>{{ __('Inactive') }}</x-admin.badge>
                            @endunless
                            @foreach ($vendor->categories as $vendorCategory)
                                <x-admin.badge wire:key="vendor-{{ $vendor->id }}-category-{{ $vendorCategory->id }}" variant="brand">{{ $vendorCategory->name }}</x-admin.badge>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-4">{{ $this->vendors->links() }}</div>
        @endif
    </div>

    <x-admin.modal name="vendor-form" :title="$editingVendorId ? __('Edit vendor') : __('Add vendor')" max-width="xl">
        <form wire:submit="save" id="vendor-form" class="grid gap-4 sm:grid-cols-2">
            <x-admin.field :label="__('Name')" for="vendor-name" name="name" required>
                <x-admin.input id="vendor-name" wire:model="name" />
            </x-admin.field>

            <x-admin.field :label="__('Type')" for="vendor-type" name="vendorType" required>
                <x-admin.select id="vendor-type" wire:model="vendorType" :options="\App\Enums\VendorType::options()" />
            </x-admin.field>

            <x-admin.field :label="__('Tax number')" for="vendor-tax" name="taxNumber">
                <x-admin.input id="vendor-tax" wire:model="taxNumber" />
            </x-admin.field>

            <x-admin.field :label="__('Payment details')" for="vendor-payment" name="paymentDetails" :hint="__('Bank account or mobile money number.')">
                <x-admin.input id="vendor-payment" wire:model="paymentDetails" />
            </x-admin.field>

            @if ($this->categories->isNotEmpty())
                <x-admin.field :label="__('Categories')" name="categoryIds" class="sm:col-span-2">
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach ($this->categories as $categoryId => $categoryName)
                            <label wire:key="vendor-category-option-{{ $categoryId }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-sm ring-1 ring-stone-200 transition has-checked:bg-brand-50 has-checked:ring-brand-300">
                                <input type="checkbox" value="{{ $categoryId }}" wire:model="categoryIds" class="size-4 accent-brand-500" />
                                <span class="truncate">{{ $categoryName }}</span>
                            </label>
                        @endforeach
                    </div>
                </x-admin.field>
            @endif

            <x-admin.field :label="__('Notes')" for="vendor-notes" name="notes" class="sm:col-span-2">
                <x-admin.textarea id="vendor-notes" wire:model="notes" rows="3" />
            </x-admin.field>

            <x-admin.toggle wire:model="isActive" :label="__('Active')" :description="__('Inactive vendors are hidden when filtering for active ones.')" class="sm:col-span-2" />
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="vendor-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingVendorId ? __('Save changes') : __('Add vendor') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
