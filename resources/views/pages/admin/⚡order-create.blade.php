<?php

use App\Enums\CustomerType;
use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Services\CustomerService;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('New order')] class extends Component {
    public const int MAX_SEARCH_RESULTS = 8;

    public const int MAX_CUSTOMER_RESULTS = 6;

    public const int ITEMS_STEP = 1;

    public const int CUSTOMER_STEP = 2;

    public const int PAYMENT_STEP = 3;

    /**
     * The step on screen: first the items are picked, then the customer (and, for hires, the hire details) are captured, then the payment.
     */
    public int $step = self::ITEMS_STEP;

    public string $productSearch = '';

    /**
     * Lines on the order, one per product.
     *
     * @var list<array{product_id: int, type: string, quantity: int|string, unit_price: string}>
     */
    public array $items = [];

    public string $status = 'pending';

    /**
     * Whether the order is for an 'existing' customer or a 'new' one captured here.
     */
    public string $customerMode = 'existing';

    public string $customerSearch = '';

    public ?int $customerId = null;

    public string $customerName = '';

    public string $customerType = 'individual';

    public string $customerEmail = '';

    public string $customerPhoneCountryId = '';

    public string $customerPhone = '';

    public string $customerNotes = '';

    public string $hireStartDate = '';

    public string $hireEndDate = '';

    public string $idType = 'national_id';

    public string $securityDepositAmount = '0';

    public string $paymentMethod = 'cash';

    /**
     * What is paid now towards the order total: anything from nothing up to the full total.
     */
    public string $amountPaid = '';

    /**
     * Whether the security deposit of a hire is taken now.
     */
    public bool $depositReceived = true;

    public string $paymentReference = '';

    public function mount(CustomerService $customerService): void
    {
        $this->hireStartDate = now()->toDateString();
        $this->customerPhoneCountryId = (string) $customerService->defaultPhoneCountry()?->id;
    }

    /**
     * Active products whose name matches the search, or whose ID matches it exactly ("12" or "#12"). An exact ID match is listed first.
     * Products whose whole stock is already on the order are left out.
     *
     * @return Collection<int, Product>
     */
    #[Computed]
    public function productResults(): Collection
    {
        return app(OrderService::class)->searchOrderableProducts($this->productSearch, self::MAX_SEARCH_RESULTS, $this->quantitiesOnOrder());
    }

    /**
     * The quantity of each product already on the order, keyed by product ID.
     *
     * @return array<int, int>
     */
    protected function quantitiesOnOrder(): array
    {
        $quantities = [];

        foreach ($this->items as $item) {
            $quantities[(int) $item['product_id']] = ($quantities[(int) $item['product_id']] ?? 0) + (int) $item['quantity'];
        }

        return $quantities;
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
    public function includesHire(): bool
    {
        return app(OrderService::class)->includesHire($this->items);
    }

    /**
     * The security deposit taken now: only for hires, and only when it is received.
     */
    #[Computed]
    public function depositPaid(): string
    {
        return $this->includesHire && $this->depositReceived && is_numeric($this->securityDepositAmount)
            ? number_format(max((float) $this->securityDepositAmount, 0), 2, '.', '')
            : '0.00';
    }

    /**
     * What is still owed on the order total after this payment.
     */
    #[Computed]
    public function balanceDue(): string
    {
        $amountPaid = is_numeric($this->amountPaid) ? (float) $this->amountPaid : 0.0;

        return number_format(max((float) $this->total - $amountPaid, 0), 2, '.', '');
    }

    /**
     * Customers whose name, email or phone number matches the customer search.
     *
     * @return Collection<int, Customer>
     */
    #[Computed]
    public function customerResults(): Collection
    {
        return app(CustomerService::class)->search($this->customerSearch, self::MAX_CUSTOMER_RESULTS);
    }

    #[Computed]
    public function selectedCustomer(): ?Customer
    {
        return $this->customerId
            ? Customer::query()->with(['emails' => fn ($query) => $query->orderByDesc('is_primary'), 'phones' => fn ($query) => $query->with('country')->orderByDesc('is_primary')])->find($this->customerId)
            : null;
    }

    /**
     * Dial code options keyed by country id, e.g. "Uganda (+256)".
     *
     * @return SupportCollection<int, string>
     */
    #[Computed(persist: true)]
    public function phoneCountries(): SupportCollection
    {
        return Country::query()
            ->orderBy('name')
            ->get(['id', 'name', 'dial_code'])
            ->mapWithKeys(fn (Country $country): array => [$country->id => "{$country->name} ({$country->dial_code})"]);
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

        if (($this->quantitiesOnOrder()[$product->id] ?? 0) >= $product->quantity) {
            $this->dispatch('toast', message: __('All :count of :name are already on the order.', ['count' => $product->quantity, 'name' => $product->name]), variant: 'danger');

            return;
        }

        $existingIndex = array_search($product->id, array_column($this->items, 'product_id'), true);

        if ($existingIndex !== false) {
            $this->items[$existingIndex]['quantity'] = (int) $this->items[$existingIndex]['quantity'] + 1;
        } else {
            $this->items[] = [
                'product_id' => $product->id,
                'type' => OrderItemType::Hire->value,
                'quantity' => 1,
                'unit_price' => (string) ($product->suggested_rent_amount ?? ''),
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

    /**
     * Checks the items and moves on to the customer step. The amount paid starts at the (possibly changed) order total.
     */
    public function continueToCustomer(): void
    {
        $this->validateItems();

        $this->amountPaid = $this->total;
        $this->step = self::CUSTOMER_STEP;
    }

    /**
     * Checks the customer and hire details and moves on to the payment step.
     */
    public function continueToPayment(): void
    {
        $this->validateCustomerStep();

        $this->step = self::PAYMENT_STEP;
    }

    public function backToItems(): void
    {
        $this->resetValidation();

        $this->step = self::ITEMS_STEP;
    }

    public function backToCustomer(): void
    {
        $this->resetValidation();

        $this->step = self::CUSTOMER_STEP;
    }

    public function selectCustomer(int $customerId): void
    {
        $this->customerId = Customer::query()->findOrFail($customerId)->id;
        $this->customerSearch = '';

        $this->resetErrorBag('customerId');
        unset($this->selectedCustomer);
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;

        unset($this->selectedCustomer);
    }

    /**
     * Switches to capturing a new customer, starting with the name that was searched for.
     */
    public function addSearchedCustomer(): void
    {
        $this->customerMode = 'new';
        $this->customerName = trim($this->customerSearch);
        $this->customerSearch = '';

        $this->resetErrorBag('customerId');
    }

    public function save(OrderService $orderService, CustomerService $customerService): void
    {
        try {
            $validatedItems = $this->validateItems();
        } catch (ValidationException $exception) {
            $this->step = self::ITEMS_STEP;

            throw $exception;
        }

        try {
            $validated = $this->validateCustomerStep();
        } catch (ValidationException $exception) {
            $this->step = self::CUSTOMER_STEP;

            throw $exception;
        }

        $validatedPayment = $this->validate([
            'amountPaid' => ['required', 'numeric', 'min:0', "max:{$this->total}"],
            'depositReceived' => ['boolean'],
            'paymentMethod' => [Rule::requiredIf((float) $this->amountPaid > 0 || (float) $this->depositPaid > 0), 'nullable', Rule::enum(PaymentMethod::class)],
            'paymentReference' => ['nullable', 'string', 'max:255'],
        ], [
            'amountPaid.max' => __('No more than the order total of :max.'),
        ], [
            'amountPaid' => __('amount paid'),
            'paymentMethod' => __('payment method'),
            'paymentReference' => __('reference'),
        ]);

        $includesHire = $orderService->includesHire($this->items);
        $depositPaid = $this->depositPaid;

        $order = DB::transaction(function () use ($validated, $validatedItems, $validatedPayment, $includesHire, $depositPaid, $orderService, $customerService): Order {
            $customer = $validated['customerMode'] === 'new'
                ? $customerService->save(null, [
                    'name' => $validated['customerName'],
                    'type' => $validated['customerType'],
                    'about' => $validated['customerNotes'],
                    'email' => $validated['customerEmail'],
                    'phone' => $validated['customerPhone'],
                    'phone_country_id' => $validated['customerPhoneCountryId'],
                ])
                : Customer::query()->findOrFail($validated['customerId']);

            return $orderService->create(
                auth()->user(),
                $customer,
                OrderStatus::from($validated['status']),
                array_map(fn (array $item): array => [
                    'product_id' => (int) $item['product_id'],
                    'type' => OrderItemType::from($item['type']),
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ], array_values($validatedItems['items'])),
                $includesHire ? [
                    'id_type' => IdType::from($validated['idType']),
                    'hire_start_date' => $validated['hireStartDate'],
                    'hire_end_date' => $validated['hireEndDate'],
                    'security_deposit_amount' => $validated['securityDepositAmount'],
                ] : null,
                [
                    'payment_method' => PaymentMethod::tryFrom((string) $validatedPayment['paymentMethod']) ?? PaymentMethod::Cash,
                    'amount' => $validatedPayment['amountPaid'],
                    'deposit' => $depositPaid,
                    'reference' => $validatedPayment['paymentReference'],
                ],
            );
        });

        session()->flash('toast', ['message' => __('Order #:id created.', ['id' => $order->id]), 'variant' => 'success']);

        $this->redirectRoute('admin.orders', navigate: true);
    }

    /**
     * Validates the status, the customer and, when anything is hired, the hire details.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    protected function validateCustomerStep(): array
    {
        $rules = [
            'status' => ['required', Rule::enum(OrderStatus::class)->except([OrderStatus::Cancelled])],
            'customerMode' => ['required', Rule::in(['existing', 'new'])],
        ];

        $rules += $this->customerMode === 'new' ? [
            'customerName' => ['required', 'string', 'max:255'],
            'customerType' => ['required', Rule::enum(CustomerType::class)],
            'customerEmail' => ['nullable', 'email', 'max:255'],
            'customerPhoneCountryId' => ['required_with:customerPhone', 'nullable', Rule::exists('countries', 'id')],
            'customerPhone' => ['nullable', 'string', 'max:30'],
            'customerNotes' => ['nullable', 'string', 'max:2000'],
        ] : [
            'customerId' => ['required', 'integer', Rule::exists('customers', 'id')],
        ];

        if ($this->includesHire) {
            $rules += [
                'hireStartDate' => ['required', 'date'],
                'hireEndDate' => ['required', 'date', 'after_or_equal:hireStartDate'],
                'idType' => ['required', Rule::enum(IdType::class)],
                'securityDepositAmount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            ];
        }

        return $this->validate($rules, [
            'customerId.required' => __('Pick a customer, or add a new one.'),
        ], [
            'customerName' => __('name'),
            'customerType' => __('type'),
            'customerEmail' => __('email'),
            'customerPhoneCountryId' => __('country code'),
            'customerPhone' => __('phone'),
            'customerNotes' => __('notes'),
            'hireStartDate' => __('pick up date'),
            'hireEndDate' => __('due back date'),
            'idType' => __('ID held'),
            'securityDepositAmount' => __('deposit'),
        ]);
    }

    /**
     * Validates the order lines: each must be an active product, in stock in the quantity asked for, and priced.
     *
     * @return array{items: list<array{product_id: int|string, type: string, quantity: int|string, unit_price: string}>}
     *
     * @throws ValidationException
     */
    protected function validateItems(): array
    {
        $rules = [
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->where('status', ProductStatus::Active->value)],
            'items.*.type' => ['required', Rule::enum(OrderItemType::class)],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ];

        foreach ($this->items as $index => $item) {
            $inStock = $this->selectedProducts->get($item['product_id'])?->quantity ?? 0;

            $rules["items.{$index}.quantity"] = ['required', 'integer', 'min:1', "max:{$inStock}"];
        }

        return $this->validate($rules, [
            'items.required' => __('Add at least one product to the order.'),
            'items.*.quantity.max' => __('Only :max in stock.'),
        ], [
            'items.*.type' => __('type'),
            'items.*.quantity' => __('quantity'),
            'items.*.unit_price' => __('price'),
        ]);
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('New order')" :description="match ($step) { $this::ITEMS_STEP => __('Find products by ID or name and add them to the order.'), $this::CUSTOMER_STEP => __('Capture who the order is for.'), default => __('Take payment for the order.') }">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Orders') => route('admin.orders'), __('New order') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="chevron-left" :href="route('admin.orders')" wire:navigate>{{ __('All orders') }}</x-admin.button>
    </x-admin.page-header>

    {{-- Steps --}}
    <ol class="flex flex-wrap items-center gap-x-3 gap-y-2 text-sm" aria-label="{{ __('Order steps') }}">
        @foreach ([$this::ITEMS_STEP => __('Items'), $this::CUSTOMER_STEP => $this->includesHire ? __('Customer & hire') : __('Customer'), $this::PAYMENT_STEP => __('Payment')] as $number => $label)
            @php($isCurrentStep = $step === $number)
            @php($isDoneStep = $step > $number)

            <li wire:key="order-step-{{ $number }}" class="flex items-center gap-3">
                @unless ($loop->first)
                    <span @class(['h-px w-8 sm:w-14', 'bg-brand-300' => $isCurrentStep || $isDoneStep, 'bg-stone-200' => ! $isCurrentStep && ! $isDoneStep]) aria-hidden="true"></span>
                @endunless
                <span @if ($isCurrentStep) aria-current="step" @endif @class(['flex items-center gap-2 font-medium', 'text-stone-900' => $isCurrentStep, 'text-stone-500' => ! $isCurrentStep])>
                    <span @class([
                        'grid size-7 place-items-center rounded-full text-xs font-semibold',
                        'bg-brand-500 text-white shadow-sm shadow-brand-500/25' => $isCurrentStep,
                        'bg-brand-100 text-brand-700' => $isDoneStep,
                        'bg-stone-100 text-stone-500' => ! $isCurrentStep && ! $isDoneStep,
                    ])>
                        @if ($isDoneStep)
                            <x-admin.icon name="check" class="size-3.5" />
                        @else
                            {{ $number }}
                        @endif
                    </span>
                    {{ $label }}
                </span>
            </li>
        @endforeach
    </ol>

    <form wire:submit="{{ match ($step) { $this::ITEMS_STEP => 'continueToCustomer', $this::CUSTOMER_STEP => 'continueToPayment', default => 'save' } }}" class="grid items-start gap-6 lg:grid-cols-3">
        @if ($step === $this::ITEMS_STEP)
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
                            class="absolute inset-x-0 top-full z-20 mt-2 rounded-xl bg-white p-1.5 shadow-xl ring-1 shadow-stone-900/10 ring-stone-200"
                        >
                            <div wire:loading.flex wire:target="productSearch" class="items-center gap-2 px-3 py-2 text-xs text-stone-500">
                                <x-admin.spinner class="size-3.5" /> {{ __('Searching…') }}
                            </div>

                            <ul x-ref="results" id="product-search-results" role="listbox" wire:loading.class="opacity-60" wire:target="productSearch" class="max-h-80 overflow-y-auto overscroll-contain scrollbar-thin">
                                @foreach ($this->productResults as $result)
                                    <li
                                        wire:key="product-result-{{ $result->id }}"
                                        role="option"
                                        x-bind:aria-selected="active === {{ $loop->index }}"
                                        x-bind:class="active === {{ $loop->index }} ? 'bg-brand-50' : ''"
                                        x-on:mouseenter="active = {{ $loop->index }}"
                                        x-effect="active === {{ $loop->index }} && $el.scrollIntoView({ block: 'nearest' })"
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
                                            <x-admin.input id="item-{{ $index }}-price" type="number" min="0" step="100" wire:model.live.debounce.400ms="items.{{ $index }}.unit_price" :prefix="config('app.currency')" />
                                        </x-admin.field>
                                    </div>

                                    @foreach (['product_id', 'type', 'quantity', 'unit_price'] as $field)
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
        @elseif ($step === $this::CUSTOMER_STEP)
            <div class="flex flex-col gap-6 lg:col-span-2">
                <x-admin.card :title="__('Customer')" :description="__('Who the order is for.')">
                    <x-slot:actions>
                        <x-admin.segmented wire:model.live="customerMode" name="customer-mode" :options="['existing' => __('Existing'), 'new' => __('New customer')]" />
                    </x-slot:actions>

                    @if ($customerMode === 'existing')
                        @if ($customer = $this->selectedCustomer)
                            @php($primaryEmail = $customer->emails->first())
                            @php($primaryPhone = $customer->phones->first())

                            <div class="flex items-center gap-3 rounded-xl p-4 ring-1 ring-stone-200/70">
                                <x-admin.avatar :name="$customer->name" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-stone-900">{{ $customer->name }}</p>
                                    <p class="truncate text-xs text-stone-500">
                                        {{ $customer->type->label() }}
                                        @if ($primaryEmail) · {{ $primaryEmail->email_address }} @endif
                                        @if ($primaryPhone) · {{ trim(($primaryPhone->country?->dial_code ?? '').' '.$primaryPhone->phone) }} @endif
                                    </p>
                                </div>
                                <x-admin.button variant="secondary" size="sm" wire:click="clearCustomer">{{ __('Change') }}</x-admin.button>
                            </div>
                        @else
                            <div class="flex flex-col gap-3">
                                <x-admin.input
                                    id="customer-search"
                                    type="search"
                                    icon="search"
                                    autocomplete="off"
                                    :aria-label="__('Search customers')"
                                    :placeholder="__('Search by name, email or phone…')"
                                    wire:model.live.debounce.250ms="customerSearch"
                                    x-on:keydown.enter.prevent
                                />

                                @if (trim($customerSearch) === '')
                                    <p class="text-sm text-stone-500">{{ __('Find a returning customer, or switch to “New customer” to capture someone new.') }}</p>
                                @elseif ($this->customerResults->isEmpty())
                                    <div wire:loading.remove wire:target="customerSearch" class="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-stone-200 px-6 py-6 text-center">
                                        <p class="text-sm text-stone-500">{{ __('No customers match “:search”.', ['search' => $customerSearch]) }}</p>
                                        <x-admin.button variant="soft" size="sm" icon="plus" wire:click="addSearchedCustomer">{{ __('Add as a new customer') }}</x-admin.button>
                                    </div>
                                @else
                                    <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70" wire:loading.class="opacity-60" wire:target="customerSearch">
                                        @foreach ($this->customerResults as $result)
                                            @php($resultEmail = $result->emails->first())
                                            @php($resultPhone = $result->phones->first())

                                            <li wire:key="customer-result-{{ $result->id }}">
                                                <button type="button" wire:click="selectCustomer({{ $result->id }})" class="flex w-full items-center gap-3 px-4 py-3 text-left transition first:rounded-t-xl last:rounded-b-xl hover:bg-brand-50 focus-visible:bg-brand-50 focus-visible:outline-none">
                                                    <x-admin.avatar :name="$result->name" size="sm" />
                                                    <span class="min-w-0 flex-1">
                                                        <span class="block truncate text-sm font-medium text-stone-900">{{ $result->name }}</span>
                                                        <span class="block truncate text-xs text-stone-500">
                                                            {{ $result->type->label() }}
                                                            @if ($resultEmail) · {{ $resultEmail->email_address }} @endif
                                                            @if ($resultPhone) · {{ trim(($resultPhone->country?->dial_code ?? '').' '.$resultPhone->phone) }} @endif
                                                        </span>
                                                    </span>
                                                    <x-admin.icon name="chevron-right" class="size-4 text-stone-400" />
                                                </button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif

                                @error('customerId')
                                    <p class="flex items-center gap-1 text-xs font-medium text-rose-600"><x-admin.icon name="alert-triangle" class="size-3.5" /> {{ $message }}</p>
                                @enderror
                            </div>
                        @endif
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-admin.field :label="__('Name')" for="customer-name" name="customerName" required>
                                <x-admin.input id="customer-name" wire:model="customerName" />
                            </x-admin.field>

                            <x-admin.field :label="__('Type')" for="customer-type" name="customerType" required>
                                <x-admin.select id="customer-type" wire:model="customerType" :options="CustomerType::options()" />
                            </x-admin.field>

                            <x-admin.field :label="__('Email')" for="customer-email" name="customerEmail" class="sm:col-span-2">
                                <x-admin.input id="customer-email" type="email" wire:model="customerEmail" icon="mail" />
                            </x-admin.field>

                            <x-admin.field :label="__('Phone')" for="customer-phone" name="customerPhone" class="sm:col-span-2" :hint="__('Pick the country, then enter the number without its country code.')">
                                <div class="flex gap-2">
                                    <div class="w-44 shrink-0 sm:w-52">
                                        <x-admin.select wire:model="customerPhoneCountryId" :options="$this->phoneCountries" :placeholder="__('Country')" :aria-label="__('Country code')" />
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <x-admin.input id="customer-phone" type="tel" wire:model="customerPhone" icon="phone" :placeholder="__('e.g. 700 123456')" />
                                    </div>
                                </div>
                                @error('customerPhoneCountryId')
                                    <p class="flex items-center gap-1 text-xs font-medium text-rose-600"><x-admin.icon name="alert-triangle" class="size-3.5" /> {{ $message }}</p>
                                @enderror
                            </x-admin.field>

                            <x-admin.field :label="__('Notes')" for="customer-notes" name="customerNotes" class="sm:col-span-2" :hint="__('Wedding date, style preferences, anything worth remembering.')">
                                <x-admin.textarea id="customer-notes" wire:model="customerNotes" rows="3" />
                            </x-admin.field>
                        </div>
                    @endif
                </x-admin.card>

                @if ($this->includesHire)
                    <x-admin.card :title="__('Hire')" :description="__('Needed because the order includes a hire.')">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-admin.field :label="__('Pick up')" for="hire-start" name="hireStartDate" required>
                                <x-admin.input id="hire-start" type="date" wire:model="hireStartDate" />
                            </x-admin.field>
                            <x-admin.field :label="__('Due back')" for="hire-end" name="hireEndDate" required>
                                <x-admin.input id="hire-end" type="date" wire:model="hireEndDate" />
                            </x-admin.field>
                            <x-admin.field :label="__('ID held')" for="hire-id-type" name="idType" required>
                                <x-admin.select id="hire-id-type" wire:model="idType" :options="collect(IdType::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()])" />
                            </x-admin.field>
                            <x-admin.field :label="__('Security deposit')" for="hire-deposit" name="securityDepositAmount" required>
                                <x-admin.input id="hire-deposit" type="number" min="0" step="any" wire:model="securityDepositAmount" :prefix="config('app.currency')" />
                            </x-admin.field>
                        </div>
                    </x-admin.card>
                @endif
            </div>
        @else
            <x-admin.card :title="__('Payment')" :description="__('Take what the customer pays now. Anything left stays owed on the order.')" class="lg:col-span-2">
                <div class="flex flex-col gap-5">
                    <dl class="grid gap-3 rounded-xl bg-stone-50 p-4 text-sm ring-1 ring-stone-200/70 sm:grid-cols-3">
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Order total') }}</dt>
                            <dd class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($this->total) }}</dd>
                        </div>
                        @if ($this->includesHire)
                            <div>
                                <dt class="text-xs text-stone-500">{{ __('Security deposit') }}</dt>
                                <dd class="font-semibold text-stone-900 tabular-nums">{{ Number::currency(is_numeric($securityDepositAmount) ? $securityDepositAmount : 0) }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs text-stone-500">{{ __('Taken now') }}</dt>
                            <dd class="font-semibold text-brand-700 tabular-nums">{{ Number::currency((is_numeric($amountPaid) ? (float) $amountPaid : 0) + (float) $this->depositPaid) }}</dd>
                        </div>
                    </dl>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-admin.field :label="__('Amount paid')" for="payment-amount" name="amountPaid" required :hint="__('Towards the order total. Enter 0 if the customer pays later.')">
                            <x-admin.input id="payment-amount" type="number" min="0" :max="$this->total" step="any" wire:model.live.debounce.400ms="amountPaid" :prefix="config('app.currency')" />
                        </x-admin.field>

                        <x-admin.field :label="__('Payment method')" for="payment-method" name="paymentMethod">
                            <x-admin.select id="payment-method" wire:model="paymentMethod" :options="PaymentMethod::options()" />
                        </x-admin.field>

                        @if ($this->includesHire && (float) $securityDepositAmount > 0)
                            <div class="sm:col-span-2">
                                <x-admin.checkbox wire:model.live="depositReceived" :label="__('Security deposit received now')" :description="__('Recorded as its own payment, so it can be matched when it is refunded.')" />
                            </div>
                        @endif

                        <x-admin.field :label="__('Reference')" for="payment-reference" name="paymentReference" class="sm:col-span-2" :hint="__('Optional, e.g. a mobile money or bank transaction ID.')">
                            <x-admin.input id="payment-reference" wire:model="paymentReference" />
                        </x-admin.field>
                    </div>
                </div>
            </x-admin.card>
        @endif

        <x-admin.card :title="__('Summary')">
            <div class="flex flex-col gap-4">
                <x-admin.field :label="__('Status')" for="order-status" name="status" required>
                    <x-admin.select id="order-status" wire:model="status" :options="collect(OrderStatus::cases())->reject(fn ($case) => $case === OrderStatus::Cancelled)->mapWithKeys(fn ($case) => [$case->value => $case->label()])" />
                </x-admin.field>

                @if ($step !== $this::ITEMS_STEP)
                    <ul class="flex flex-col gap-2 text-sm">
                        @foreach ($items as $item)
                            <li wire:key="summary-item-{{ $item['product_id'] }}" class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0 truncate text-stone-700">
                                    {{ $this->selectedProducts->get($item['product_id'])?->name ?? '#'.$item['product_id'] }}
                                    <span class="text-stone-400">× {{ $item['quantity'] }} · {{ OrderItemType::tryFrom($item['type'])?->label() }}</span>
                                </span>
                                <span class="shrink-0 text-stone-900 tabular-nums">{{ Number::currency(app(OrderService::class)->totalFor([$item])) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <dl class="divide-y divide-stone-100 text-sm">
                    <div class="flex justify-between py-2">
                        <dt class="text-stone-500">{{ __('Items') }}</dt>
                        <dd class="font-medium text-stone-900 tabular-nums">{{ Number::format(array_sum(array_map(fn (array $item): int => (int) $item['quantity'], $items))) }}</dd>
                    </div>
                    <div class="flex justify-between py-2">
                        <dt class="font-medium text-stone-700">{{ __('Total') }}</dt>
                        <dd class="text-base font-semibold text-stone-900 tabular-nums">{{ Number::currency($this->total) }}</dd>
                    </div>
                    @if ($step === $this::PAYMENT_STEP)
                        <div class="flex justify-between py-2">
                            <dt class="text-stone-500">{{ __('Balance due') }}</dt>
                            <dd @class(['font-semibold tabular-nums', 'text-amber-600' => (float) $this->balanceDue > 0, 'text-emerald-600' => (float) $this->balanceDue <= 0])>{{ Number::currency($this->balanceDue) }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($step === $this::ITEMS_STEP)
                    <x-admin.button type="submit" class="w-full" icon-trailing="chevron-right">
                        <x-admin.spinner wire:loading wire:target="continueToCustomer" class="size-4" />
                        {{ __('Continue') }}
                    </x-admin.button>
                @elseif ($step === $this::CUSTOMER_STEP)
                    <div class="flex flex-col gap-2">
                        <x-admin.button type="submit" class="w-full" icon-trailing="chevron-right">
                            <x-admin.spinner wire:loading wire:target="continueToPayment" class="size-4" />
                            {{ __('Continue to payment') }}
                        </x-admin.button>
                        <x-admin.button variant="ghost" icon="chevron-left" class="w-full" wire:click="backToItems">{{ __('Back to items') }}</x-admin.button>
                    </div>
                @else
                    <div class="flex flex-col gap-2">
                        <x-admin.button type="submit" class="w-full">
                            <x-admin.spinner wire:loading wire:target="save" class="size-4" />
                            {{ __('Create order') }}
                        </x-admin.button>
                        <x-admin.button variant="ghost" icon="chevron-left" class="w-full" wire:click="backToCustomer">{{ __('Back to customer') }}</x-admin.button>
                    </div>
                @endif
            </div>
        </x-admin.card>
    </form>
</div>
