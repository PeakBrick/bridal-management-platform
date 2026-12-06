<?php

use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Products')] class extends Component {
    use WithPagination;

    /**
     * @var list<string>
     */
    public const array SORTABLE = ['name', 'quantity', 'suggested_rent_amount', 'rent_count', 'created_at'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $location = '';

    #[Url(except: 'name')]
    public string $sortBy = 'name';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    public ?int $editingProductId = null;

    public string $name = '';

    public string $productCategoryId = '';

    public string $cleaningAmount = '0';

    public string $suggestedRentAmount = '';

    public string $quantity = '1';

    public string $status = 'active';

    public string $currentLocation = 'in_store';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category', 'location'], true)) {
            $this->resetPage();
        }
    }

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        $this->sortDirection = $this->sortBy === $column && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortBy = $column;
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        return Product::query()
            ->with(['category', 'coverImage.media'])
            ->when($this->search !== '', fn ($query) => $query->where('name', 'like', "%{$this->search}%"))
            ->when($this->category !== '', fn ($query) => $query->where('product_category_id', $this->category))
            ->when(ProductLocation::tryFrom($this->location), fn ($query, ProductLocation $location) => $query->where('current_location', $location))
            ->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'name', $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate(10);
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function categories(): Collection
    {
        return ProductCategory::query()->orderBy('name')->pluck('name', 'id');
    }

    public function create(): void
    {
        $this->resetForm();

        $this->dispatch('open-modal', name: 'product-form');
    }

    public function edit(int $productId): void
    {
        $product = Product::query()->findOrFail($productId);

        $this->resetValidation();
        $this->editingProductId = $product->id;
        $this->name = $product->name;
        $this->productCategoryId = (string) $product->product_category_id;
        $this->suggestedRentAmount = (string) $product->suggested_rent_amount;
        $this->quantity = (string) $product->quantity;
        $this->status = $product->status->value;
        $this->currentLocation = $product->current_location->value;

        $this->dispatch('open-modal', name: 'product-form');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'productCategoryId' => ['required', Rule::exists('product_categories', 'id')],
            'cleaningAmount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'suggestedRentAmount' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'currentLocation' => ['required', Rule::enum(ProductLocation::class)],
        ], attributes: [
            'productCategoryId' => __('category'),
            'cleaningAmount' => __('cleaning amount'),
            'suggestedRentAmount' => __('rent amount'),
            'currentLocation' => __('location'),
        ]);

        Product::query()->updateOrCreate(['id' => $this->editingProductId], [
            'name' => $validated['name'],
            'product_category_id' => $validated['productCategoryId'],
            'suggested_rent_amount' => $validated['suggestedRentAmount'] === '' ? null : $validated['suggestedRentAmount'],
            'quantity' => (int) $validated['quantity'],
            'status' => $validated['status'],
            'current_location' => $validated['currentLocation'],
        ]);

        $message = $this->editingProductId ? __('Product updated.') : __('Product added.');

        $this->resetForm();
        $this->dispatch('close-modal', name: 'product-form');
        $this->dispatch('toast', message: $message, variant: 'success');
    }

    public function delete(int $productId): void
    {
        $product = Product::query()->withCount('orderItems')->findOrFail($productId);

        if ($product->order_items_count > 0) {
            $this->dispatch('toast', message: __('This product is on existing orders. Archive or retire it instead.'), variant: 'danger');

            return;
        }

        $product->delete();

        $this->dispatch('toast', message: __('Product deleted.'), variant: 'success');
    }

    private function resetForm(): void
    {
        $this->reset('editingProductId', 'name', 'productCategoryId', 'cleaningAmount', 'suggestedRentAmount', 'quantity', 'status', 'currentLocation');
        $this->resetValidation();
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Products')" :description="__('Gowns, suits and accessories available to rent or sell.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Products') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" wire:click="create">{{ __('Add product') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="grid gap-3 p-5 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_12rem]">
            <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search products…')" :aria-label="__('Search products')" class="sm:col-span-2 lg:col-span-1" />
            <x-admin.select wire:model.live="category" :options="$this->categories" :placeholder="__('All categories')" :aria-label="__('Filter by category')" />
            <x-admin.select wire:model.live="location" :options="ProductLocation::options()" :placeholder="__('All locations')" :aria-label="__('Filter by location')" />
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, category, location, sort, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->products->isEmpty())
                <x-admin.empty-state icon="shirt" :title="__('No products found')" :description="__('Add your first piece or adjust the filters.')">
                    <x-admin.button icon="plus" wire:click="create">{{ __('Add product') }}</x-admin.button>
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading sortable :direction="$sortBy === 'name' ? $sortDirection : null" wire:click="sort('name')">{{ __('Product') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Location') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                        <x-admin.table.heading sortable align="right" :direction="$sortBy === 'quantity' ? $sortDirection : null" wire:click="sort('quantity')">{{ __('Quantity') }}</x-admin.table.heading>
                        <x-admin.table.heading sortable align="right" :direction="$sortBy === 'rent_count' ? $sortDirection : null" wire:click="sort('rent_count')">{{ __('Rentals') }}</x-admin.table.heading>
                        <x-admin.table.heading sortable align="right" :direction="$sortBy === 'suggested_rent_amount' ? $sortDirection : null" wire:click="sort('suggested_rent_amount')">{{ __('Rent price') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->products as $product)
                        <x-admin.table.row wire:key="product-{{ $product->id }}">
                            <x-admin.table.cell>
                                <div class="flex items-center gap-3">
                                    <a href="{{ route('admin.products.show', $product) }}" wire:navigate class="shrink-0" tabindex="-1" aria-hidden="true">
                                        @if ($product->coverImage)
                                            <img src="{{ $product->coverImage->media->url }}" alt="" loading="lazy" class="size-12 rounded-xl object-cover ring-1 ring-stone-200/60" />
                                        @else
                                            <span class="grid size-12 place-items-center rounded-xl bg-linear-to-br from-brand-50 to-brand-100 text-brand-600 ring-1 ring-brand-200/60">
                                                <x-admin.icon name="shirt" class="size-5" />
                                            </span>
                                        @endif
                                    </a>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.products.show', $product) }}" wire:navigate class="block truncate font-medium text-stone-900 hover:text-brand-600 hover:underline">{{ $product->name }}</a>
                                        <p class="text-xs text-stone-500">{{ $product->category->name }}</p>
                                    </div>
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell><x-admin.badge :variant="$product->current_location->color()" dot>{{ $product->current_location->label() }}</x-admin.badge></x-admin.table.cell>
                            <x-admin.table.cell><x-admin.badge :variant="$product->status->color()">{{ $product->status->label() }}</x-admin.badge></x-admin.table.cell>
                            <x-admin.table.cell align="right" class="tabular-nums">{{ Number::format($product->quantity) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right" class="tabular-nums">{{ Number::format($product->rent_count) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right" class="font-semibold text-stone-900 tabular-nums">{{ $product->suggested_rent_amount !== null ? Number::currency($product->suggested_rent_amount) : '—' }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <div class="flex justify-end gap-1">
                                    <x-admin.button variant="ghost" size="sm" square icon="chevron-right" :href="route('admin.products.show', $product)" wire:navigate :aria-label="__('View :name', ['name' => $product->name])" />
                                    <x-admin.button variant="ghost" size="sm" square icon="pencil" wire:click="edit({{ $product->id }})" :aria-label="__('Edit :name', ['name' => $product->name])" />
                                    <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="delete({{ $product->id }})" wire:confirm="{{ __('Delete :name?', ['name' => $product->name]) }}" :aria-label="__('Delete :name', ['name' => $product->name])" />
                                </div>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->products->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    <x-admin.modal name="product-form" :title="$editingProductId ? __('Edit product') : __('Add product')" :description="__('Details used when renting or selling this piece.')">
        <form wire:submit="save" id="product-form" class="grid gap-4 sm:grid-cols-2">
            <x-admin.field :label="__('Name')" for="product-name" name="name" required class="sm:col-span-2">
                <x-admin.input id="product-name" wire:model="name" :placeholder="__('e.g. Ivory lace mermaid gown')" />
            </x-admin.field>

            <x-admin.field :label="__('Category')" for="product-category" name="productCategoryId" required class="sm:col-span-2">
                <x-admin.select id="product-category" wire:model="productCategoryId" :options="$this->categories" :placeholder="__('Choose a category')" />
            </x-admin.field>

            <x-admin.field :label="__('Rent price')" for="product-rent" name="suggestedRentAmount" :hint="__('Suggested price per rental.')">
                <x-admin.input id="product-rent" type="number" step="100" min="0" wire:model="suggestedRentAmount" :prefix="config('app.currency')" />
            </x-admin.field>

            <x-admin.field :label="__('Quantity')" for="product-quantity" name="quantity" required :hint="__('How many of this piece you have.')">
                <x-admin.input id="product-quantity" type="number" step="1" min="0" wire:model="quantity" />
            </x-admin.field>
        </form>

        <x-slot:footer>
            <x-admin.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-admin.button>
            <x-admin.button type="submit" form="product-form">
                <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                {{ $editingProductId ? __('Save changes') : __('Add product') }}
            </x-admin.button>
        </x-slot:footer>
    </x-admin.modal>
</div>
