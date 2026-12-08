<?php

use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New order')] class extends Component {
    public const int MAX_SEARCH_RESULTS = 8;

    public string $productSearch = '';

    /**
     * Lines on the order, one per product.
     *
     * @var list<array{product_id: int, type: string, quantity: int|string, unit_price: string, is_new: bool}>
     */
    public array $items = [];

    public string $status = 'pending';

    public string $rentalStartDate = '';

    public string $rentalEndDate = '';

    public string $idType = 'national_id';

    public string $securityDepositAmount = '0';

    public function mount(): void
    {
        $this->rentalStartDate = now()->toDateString();
    }

    /**
     * Active products whose name matches the search, or whose ID matches it exactly ("12" or "#12"). An exact ID match is listed first.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function productResults(): Collection
    {
        return app(OrderService::class)->searchOrderableProducts($this->productSearch, self::MAX_SEARCH_RESULTS);
    }

    /**
     * The products on the order, keyed by ID.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function selectedProducts(): Collection
    {
        return Product::query()
            ->with(['category', 'coverImage.media'])
            ->whereIn('id', array_column($this->items, 'product_id'))
            ->get()
            ->keyBy('id');
    }

    #[Computed]
    public function total(): string
    {
        return app(OrderService::class)->totalFor($this->items);
    }

    #[Computed]
    public function includesRental(): bool
    {
        return app(OrderService::class)->includesRental($this->items);
    }

    /**
     * Adds a product to the order, or adds one more if it is already on it.
     */
    public function addProduct(int $productId, OrderService $orderService): void
    {
        $product = Product::query()->where('status', ProductStatus::Active)->findOrFail($productId);

        if (! $orderService->isOrderable($product)) {
            $this->dispatch('toast', message: __(':name has no stock to order.', ['name' => $product->name]), variant: 'danger');

            return;
        }

        $existingIndex = array_search($product->id, array_column($this->items, 'product_id'), true);

        if ($existingIndex !== false) {
            $this->items[$existingIndex]['quantity'] = (int) $this->items[$existingIndex]['quantity'] + 1;
        } else {
            $this->items[] = [
                'product_id' => $product->id,
                'type' => OrderItemType::Rental->value,
                'quantity' => 1,
                'unit_price' => (string) ($product->suggested_rent_amount ?? ''),
                'is_new' => false,
            ];
        }

        $this->productSearch = '';
        $this->resetErrorBag('items');
        unset($this->productResults, $this->selectedProducts);
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);

        $this->resetErrorBag();
        unset($this->selectedProducts);
    }

    public function save(OrderService $orderService): void
    {
        $includesRental = $orderService->includesRental($this->items);

        $rules = [
            'status' => ['required', Rule::enum(OrderStatus::class)->except([OrderStatus::Cancelled])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('status', ProductStatus::Active->value)],
            'items.*.type' => ['required', Rule::enum(OrderItemType::class)],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'items.*.is_new' => ['boolean'],
        ];

        foreach ($this->items as $index => $item) {
            $inStock = $this->selectedProducts->get($item['product_id'])?->quantity ?? 0;

            $rules["items.{$index}.quantity"] = ['required', 'integer', 'min:1', "max:{$inStock}"];
        }

        if ($includesRental) {
            $rules += [
                'rentalStartDate' => ['required', 'date'],
                'rentalEndDate' => ['required', 'date', 'after_or_equal:rentalStartDate'],
                'idType' => ['required', Rule::enum(IdType::class)],
                'securityDepositAmount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            ];
        }

        $validated = $this->validate($rules, [
            'items.required' => __('Add at least one product to the order.'),
            'items.*.quantity.max' => __('Only :max in stock.'),
        ], [
            'items.*.type' => __('type'),
            'items.*.quantity' => __('quantity'),
            'items.*.unit_price' => __('price'),
            'rentalStartDate' => __('pick up date'),
            'rentalEndDate' => __('due back date'),
            'idType' => __('ID held'),
            'securityDepositAmount' => __('deposit'),
        ]);

        $order = $orderService->create(
            auth()->user(),
            OrderStatus::from($validated['status']),
            array_map(fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'type' => OrderItemType::from($item['type']),
                'quantity' => (int) $item['quantity'],
                'unit_price' => $item['unit_price'],
                'is_new' => (bool) ($item['is_new'] ?? false),
            ], array_values($validated['items'])),
            $includesRental ? [
                'id_type' => IdType::from($validated['idType']),
                'rental_start_date' => $validated['rentalStartDate'],
                'rental_end_date' => $validated['rentalEndDate'],
                'security_deposit_amount' => $validated['securityDepositAmount'],
            ] : null,
        );

        session()->flash('toast', ['message' => __('Order #:id created.', ['id' => $order->id]), 'variant' => 'success']);

        $this->redirectRoute('admin.orders', navigate: true);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('New order')" :description="__('Find products by ID or name and add them to the order.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Orders') => route('admin.orders'), __('New order') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="chevron-left" :href="route('admin.orders')" wire:navigate>{{ __('All orders') }}</x-admin.button>
    </x-admin.page-header>

    <form wire:submit="save" class="grid items-start gap-6 lg:grid-cols-3">
        <x-admin.card :title="__('Products')" :description="__('Type a product ID (e.g. 12 or #12) or part of its name.')" class="lg:col-span-2">
            <div class="flex flex-col gap-5">
                {{-- Product search --}}
                <div
                    x-data="{ open: false, active: 0 }"
                    x-on:click.outside="open = false"
                    x-on:keydown.escape="open = false"
                    class="relative"
                >
                    <x-admin.input
                        id="product-search"
                        type="search"
                        icon="search"
                        autocomplete="off"
                        role="combobox"
                        aria-controls="product-search-results"
                        aria-autocomplete="list"
                        x-bind:aria-expanded="open"
                        :aria-label="__('Search products')"
                        :placeholder="__('Search by product ID or name…')"
                        wire:model.live.debounce.250ms="productSearch"
                        x-on:focus="open = true"
                        x-on:input="open = true; active = 0"
                        x-on:keydown.down.prevent="open = true; active = Math.min(active + 1, ($refs.results?.children.length ?? 1) - 1)"
                        x-on:keydown.up.prevent="active = Math.max(active - 1, 0)"
                        x-on:keydown.enter.prevent="$refs.results?.children[active]?.click()"
                    />

                    <div
                        x-show="open && $wire.productSearch.trim() !== ''"
                        x-cloak
                        x-transition.opacity.duration.100ms
                        class="absolute inset-x-0 top-full z-20 mt-2 max-h-96 overflow-y-auto rounded-xl bg-white p-1.5 shadow-xl ring-1 shadow-stone-900/10 ring-stone-200 scrollbar-thin"
                    >
                        <div wire:loading.flex wire:target="productSearch" class="items-center gap-2 px-3 py-2 text-xs text-stone-500">
                            <x-admin.spinner class="size-3.5" /> {{ __('Searching…') }}
                        </div>

                        <ul x-ref="results" id="product-search-results" role="listbox" wire:loading.class="opacity-60" wire:target="productSearch">
                            @foreach ($this->productResults as $result)
                                <li
                                    wire:key="product-result-{{ $result->id }}"
                                    role="option"
                                    x-bind:aria-selected="active === {{ $loop->index }}"
                                    x-bind:class="active === {{ $loop->index }} ? 'bg-brand-50' : ''"
                                    x-on:mouseenter="active = {{ $loop->index }}"
                                    wire:click="addProduct({{ $result->id }})"
                                    class="flex cursor-pointer items-center gap-3 rounded-lg px-2.5 py-2"
                                >
                                    <x-admin.product-thumbnail :product="$result" size="lg" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-stone-900">{{ $result->name }}</p>
                                        <p class="truncate text-xs text-stone-500">#{{ $result->id }} · {{ $result->category->name }} · {{ trans_choice(':count in stock|:count in stock', $result->quantity) }}</p>
                                    </div>
                                    <div class="flex shrink-0 flex-col items-end gap-1">
                                        <span class="text-sm font-semibold text-stone-900 tabular-nums">{{ $result->suggested_rent_amount !== null ? Number::currency($result->suggested_rent_amount) : '—' }}</span>
                                        <x-admin.badge :variant="$result->current_location->color()" dot>{{ $result->current_location->label() }}</x-admin.badge>
                                    </div>
                                </li>
                            @endforeach
                        </ul>

                        @if (trim($productSearch) !== '' && $this->productResults->isEmpty())
                            <p wire:loading.remove wire:target="productSearch" class="px-3 py-6 text-center text-sm text-stone-500">
                                {{ __('No active products match “:search”.', ['search' => $productSearch]) }}
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Order lines --}}
                @if ($items === [])
                    <div class="rounded-xl border-2 border-dashed border-stone-200 px-6 py-10 text-center">
                        <x-admin.icon name="shopping-bag" class="mx-auto size-6 text-stone-300" />
                        <p class="mt-2 text-sm text-stone-500">{{ __('No products yet. Search above to add one.') }}</p>
                    </div>
                @else
                    <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70">
                        @foreach ($items as $index => $item)
                            @php($product = $this->selectedProducts->get($item['product_id']))

                            <li wire:key="order-item-{{ $item['product_id'] }}" class="flex flex-col gap-3 p-4">
                                <div class="flex items-start gap-3">
                                    @if ($product)
                                        <x-admin.product-thumbnail :product="$product" size="lg" />
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-medium text-stone-900">{{ $product?->name ?? __('Unavailable product') }}</p>
                                        <p class="truncate text-xs text-stone-500">
                                            #{{ $item['product_id'] }}
                                            @if ($product) · {{ $product->category->name }} · {{ trans_choice(':count in stock|:count in stock', $product->quantity) }} @endif
                                        </p>
                                        <x-admin.checkbox wire:model="items.{{ $index }}.is_new" :label="__('First wearer')" class="mt-2" />
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <span class="text-sm font-semibold text-stone-900 tabular-nums">{{ Number::currency(app(OrderService::class)->totalFor([$item])) }}</span>
                                        <x-admin.button variant="ghost-danger" size="sm" square icon="trash" wire:click="removeItem({{ $index }})" :aria-label="__('Remove :name', ['name' => $product?->name ?? '#'.$item['product_id']])" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-3 gap-3">
                                    <x-admin.field :label="__('Type')" for="item-{{ $index }}-type">
                                        <x-admin.select id="item-{{ $index }}-type" wire:model.live="items.{{ $index }}.type" :options="collect(OrderItemType::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])" />
                                    </x-admin.field>
                                    <x-admin.field :label="__('Quantity')" for="item-{{ $index }}-quantity">
                                        <x-admin.input id="item-{{ $index }}-quantity" type="number" min="1" step="1" :max="$product?->quantity" wire:model.live.debounce.400ms="items.{{ $index }}.quantity" />
                                    </x-admin.field>
                                    <x-admin.field :label="__('Unit price')" for="item-{{ $index }}-price">
                                        <x-admin.input id="item-{{ $index }}-price" type="number" min="0" step="any" wire:model.live.debounce.400ms="items.{{ $index }}.unit_price" :prefix="config('app.currency')" />
                                    </x-admin.field>
                                </div>

                                @foreach (['product_id', 'type', 'quantity', 'unit_price', 'is_new'] as $field)
                                    @error("items.{$index}.{$field}")
                                        <p class="flex items-center gap-1 text-xs font-medium text-rose-600"><x-admin.icon name="alert-triangle" class="size-3.5" /> {{ $message }}</p>
                                    @enderror
                                @endforeach
                            </li>
                        @endforeach
                    </ul>
                @endif

                @error('items')
                    <x-admin.alert variant="danger">{{ $message }}</x-admin.alert>
                @enderror
            </div>
        </x-admin.card>

        <div class="flex flex-col gap-6">
            <x-admin.card :title="__('Summary')">
                <div class="flex flex-col gap-4">
                    <x-admin.field :label="__('Status')" for="order-status" name="status" required>
                        <x-admin.select id="order-status" wire:model="status" :options="collect(OrderStatus::cases())->reject(fn ($case) => $case === OrderStatus::Cancelled)->mapWithKeys(fn ($case) => [$case->value => $case->label()])" />
                    </x-admin.field>

                    <dl class="divide-y divide-stone-100 text-sm">
                        <div class="flex justify-between py-2">
                            <dt class="text-stone-500">{{ __('Items') }}</dt>
                            <dd class="font-medium text-stone-900 tabular-nums">{{ Number::format(array_sum(array_map(fn (array $item): int => (int) $item['quantity'], $items))) }}</dd>
                        </div>
                        <div class="flex justify-between py-2">
                            <dt class="font-medium text-stone-700">{{ __('Total') }}</dt>
                            <dd class="text-base font-semibold text-stone-900 tabular-nums">{{ Number::currency($this->total) }}</dd>
                        </div>
                    </dl>

                    <x-admin.button type="submit" class="w-full">
                        <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                        {{ __('Create order') }}
                    </x-admin.button>
                </div>
            </x-admin.card>

            @if ($this->includesRental)
                <x-admin.card :title="__('Rental')" :description="__('Needed because the order includes a rental.')">
                    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
                        <x-admin.field :label="__('Pick up')" for="rental-start" name="rentalStartDate" required>
                            <x-admin.input id="rental-start" type="date" wire:model="rentalStartDate" />
                        </x-admin.field>
                        <x-admin.field :label="__('Due back')" for="rental-end" name="rentalEndDate" required>
                            <x-admin.input id="rental-end" type="date" wire:model="rentalEndDate" />
                        </x-admin.field>
                        <x-admin.field :label="__('ID held')" for="rental-id-type" name="idType" required>
                            <x-admin.select id="rental-id-type" wire:model="idType" :options="collect(IdType::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])" />
                        </x-admin.field>
                        <x-admin.field :label="__('Security deposit')" for="rental-deposit" name="securityDepositAmount" required>
                            <x-admin.input id="rental-deposit" type="number" min="0" step="any" wire:model="securityDepositAmount" :prefix="config('app.currency')" />
                        </x-admin.field>
                    </div>
                </x-admin.card>
            @endif
        </div>
    </form>
</div>
