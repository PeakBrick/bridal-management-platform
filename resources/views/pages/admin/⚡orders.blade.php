<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Models\HireDetail;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Orders')] class extends Component {
    use WithPagination;

    /**
     * Columns the table may be sorted by.
     *
     * @var list<string>
     */
    public const array SORTABLE = ['id', 'created_at', 'total_amount'];

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: 'created_at')]
    public string $sortBy = 'created_at';

    #[Url(except: 'desc')]
    public string $sortDirection = 'desc';

    public ?int $viewingOrderId = null;

    /**
     * Whether the payment form is open in the order details.
     */
    public bool $recordingPayment = false;

    /**
     * What the payment is for: the order 'balance', or the hire's security 'deposit'.
     */
    public string $paymentFor = 'balance';

    public string $paymentAmount = '';

    public string $paymentMethod = 'cash';

    public string $paymentDate = '';

    public string $paymentReference = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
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
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return Order::query()
            ->with(['user', 'hireDetail'])
            ->withCount('items')
            ->when(OrderStatus::tryFrom($this->status), fn ($query, OrderStatus $status) => $query->where('status', $status))
            ->when($this->search !== '', function ($query): void {
                $term = ltrim($this->search, '#');

                $query->where(fn ($query) => $query
                    ->where('id', is_numeric($term) ? (int) $term : 0)
                    ->orWhereRelation('user', 'full_name', 'like', "%{$term}%"));
            })
            ->orderBy(in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'created_at', $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10);
    }

    /**
     * Order counts per status, for the filter tabs.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        return app(OrderService::class)->countsByStatus();
    }

    #[Computed]
    public function viewingOrder(): ?Order
    {
        return $this->viewingOrderId
            ? Order::query()->with(['user', 'customer', 'items.product.coverImage.media', 'hireDetail.transactions', 'transactions', 'tasks'])->find($this->viewingOrderId)
            : null;
    }

    /**
     * What has been paid on the order being viewed, what is still owed and any security deposit not yet received.
     *
     * @return array{paid: string, balance: string, depositOutstanding: string}|null
     */
    #[Computed]
    public function viewingOrderPayments(): ?array
    {
        $order = $this->viewingOrder;

        if (! $order) {
            return null;
        }

        $orderService = app(OrderService::class);

        return [
            'paid' => $orderService->amountPaid($order),
            'balance' => $orderService->balanceDue($order),
            'depositOutstanding' => $orderService->depositOutstanding($order),
        ];
    }

    public function showOrder(int $orderId): void
    {
        $this->viewingOrderId = $orderId;
        $this->recordingPayment = false;
        unset($this->viewingOrder, $this->viewingOrderPayments);

        $this->dispatch('open-modal', name: 'order-details');
    }

    /**
     * Opens the order with its payment form, ready to take the balance (or, once that is paid, the outstanding deposit).
     */
    public function startPayment(int $orderId): void
    {
        $this->showOrder($orderId);

        $payments = $this->viewingOrderPayments;

        $this->resetValidation();
        $this->reset('paymentMethod', 'paymentReference');
        $this->paymentFor = (float) $payments['balance'] <= 0 && (float) $payments['depositOutstanding'] > 0 ? 'deposit' : 'balance';
        $this->paymentAmount = $this->outstandingFor($this->paymentFor);
        $this->paymentDate = today()->toDateString();
        $this->recordingPayment = true;
    }

    public function updatedPaymentFor(): void
    {
        $this->paymentAmount = $this->outstandingFor($this->paymentFor);
    }

    public function cancelPayment(): void
    {
        $this->recordingPayment = false;
        $this->resetValidation();
    }

    public function recordPayment(OrderService $orderService): void
    {
        $order = Order::query()->with('hireDetail')->findOrFail($this->viewingOrderId);

        if ($order->status === OrderStatus::Cancelled) {
            throw ValidationException::withMessages(['paymentAmount' => __('Payments cannot be taken on a cancelled order.')]);
        }

        $outstanding = $this->paymentFor === 'deposit' ? $orderService->depositOutstanding($order) : $orderService->balanceDue($order);

        $validated = $this->validate([
            'paymentFor' => ['required', Rule::in(['balance', 'deposit'])],
            'paymentAmount' => ['required', 'numeric', 'gt:0', "max:{$outstanding}"],
            'paymentMethod' => ['required', Rule::enum(PaymentMethod::class)],
            'paymentDate' => ['required', 'date', 'before_or_equal:today'],
            'paymentReference' => ['nullable', 'string', 'max:255'],
        ], [
            'paymentAmount.max' => (float) $outstanding > 0 ? __('Only :max is outstanding.') : __('Nothing is outstanding.'),
        ], [
            'paymentAmount' => __('amount'),
            'paymentMethod' => __('payment method'),
            'paymentDate' => __('date'),
            'paymentReference' => __('reference'),
        ]);

        $payment = [
            'payment_method' => $validated['paymentMethod'],
            'amount' => $validated['paymentAmount'],
            'transaction_date' => $validated['paymentDate'],
            'reference' => $validated['paymentReference'],
        ];

        if ($validated['paymentFor'] === 'deposit') {
            $orderService->addDeposit($order->hireDetail, auth()->user(), $payment);
        } else {
            $orderService->addPayment($order, auth()->user(), $payment);
        }

        $this->recordingPayment = false;
        unset($this->viewingOrder, $this->viewingOrderPayments);

        $this->dispatch('toast', message: __('Payment recorded on order #:id.', ['id' => $order->id]), variant: 'success');
    }

    /**
     * What is outstanding on the order being viewed for the given purpose: 'balance' or 'deposit'.
     */
    private function outstandingFor(string $paymentFor): string
    {
        $payments = $this->viewingOrderPayments;

        return $paymentFor === 'deposit' ? ($payments['depositOutstanding'] ?? '0.00') : ($payments['balance'] ?? '0.00');
    }

    public function updateStatus(int $orderId, string $status, OrderService $orderService): void
    {
        validator(['status' => $status], ['status' => ['required', Rule::enum(OrderStatus::class)]])->validate();

        $order = $orderService->updateStatus(Order::query()->findOrFail($orderId), OrderStatus::from($status));

        unset($this->statusCounts, $this->viewingOrder, $this->viewingOrderPayments);

        $this->dispatch('toast', message: __('Order #:id marked as :status.', ['id' => $order->id, 'status' => Str::lower($order->status->label())]), variant: 'success');
    }

    public function delete(int $orderId, OrderService $orderService): void
    {
        $orderService->delete(Order::query()->findOrFail($orderId));

        unset($this->statusCounts);

        $this->dispatch('close-modal', name: 'order-details');
        $this->dispatch('toast', message: __('Order deleted.'), variant: 'success');
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Orders')" :description="__('Sales and rentals captured at the boutique.')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Orders') => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button icon="plus" :href="route('admin.orders.create')" wire:navigate>{{ __('New order') }}</x-admin.button>
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="-mx-1 overflow-x-auto px-1 scrollbar-thin">
                <x-admin.segmented
                    wire:model.live="status"
                    :options="['' => __('All').' · '.$this->statusCounts['']] + collect(OrderStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label().' · '.$this->statusCounts[$case->value]])->all()"
                />
            </div>

            <div class="w-full lg:max-w-xs">
                <x-admin.input icon="search" type="search" wire:model.live.debounce.300ms="search" :placeholder="__('Search order # or staff…')" :aria-label="__('Search orders')" />
            </div>
        </div>

        <div wire:loading.class="opacity-60" wire:target="search, status, sort, gotoPage, nextPage, previousPage" class="transition-opacity">
            @if ($this->orders->isEmpty())
                <x-admin.empty-state icon="shopping-bag" :title="__('No orders found')" :description="$search || $status ? __('Try a different search or status filter.') : __('Orders will appear here once they are captured.')">
                    @if ($search || $status)
                        <x-admin.button variant="secondary" wire:click="$set('search', ''); $set('status', '')">{{ __('Clear filters') }}</x-admin.button>
                    @endif
                </x-admin.empty-state>
            @else
                <x-admin.table>
                    <x-slot:head>
                        <x-admin.table.heading sortable :direction="$sortBy === 'id' ? $sortDirection : null" wire:click="sort('id')">{{ __('Order') }}</x-admin.table.heading>
                        <x-admin.table.heading sortable :direction="$sortBy === 'created_at' ? $sortDirection : null" wire:click="sort('created_at')">{{ __('Date') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Captured by') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Type') }}</x-admin.table.heading>
                        <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                        <x-admin.table.heading sortable align="right" :direction="$sortBy === 'total_amount' ? $sortDirection : null" wire:click="sort('total_amount')">{{ __('Total') }}</x-admin.table.heading>
                        <x-admin.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-admin.table.heading>
                    </x-slot:head>

                    @foreach ($this->orders as $order)
                        <x-admin.table.row wire:key="order-{{ $order->id }}">
                            <x-admin.table.cell>
                                <button type="button" wire:click="showOrder({{ $order->id }})" class="font-semibold text-stone-900 hover:text-brand-600">#{{ $order->id }}</button>
                                <p class="text-xs text-stone-500">{{ trans_choice(':count item|:count items', $order->items_count) }}</p>
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                <p class="text-stone-800">{{ $order->created_at->format('j M Y') }}</p>
                                <p class="text-xs text-stone-500">{{ $order->created_at->format('H:i') }}</p>
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                <div class="flex items-center gap-2.5">
                                    <x-admin.avatar :name="$order->user->full_name" size="xs" />
                                    {{ $order->user->full_name }}
                                </div>
                            </x-admin.table.cell>
                            <x-admin.table.cell>
                                @if ($order->hireDetail)
                                    <x-admin.badge variant="brand" icon="rotate-ccw">{{ __('Hire') }}</x-admin.badge>
                                @else
                                    <x-admin.badge icon="shopping-bag">{{ __('Sale') }}</x-admin.badge>
                                @endif
                            </x-admin.table.cell>
                            <x-admin.table.cell><x-admin.badge :variant="$order->status->color()" dot>{{ $order->status->label() }}</x-admin.badge></x-admin.table.cell>
                            <x-admin.table.cell align="right" class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($order->total_amount) }}</x-admin.table.cell>
                            <x-admin.table.cell align="right">
                                <x-admin.dropdown>
                                    <x-slot:trigger>
                                        <x-admin.button variant="ghost" size="sm" square icon="ellipsis" :aria-label="__('Actions for order #:id', ['id' => $order->id])" />
                                    </x-slot:trigger>

                                    <x-admin.dropdown.item icon="receipt" wire:click="showOrder({{ $order->id }})">{{ __('View details') }}</x-admin.dropdown.item>
                                    @if ($order->status !== OrderStatus::Cancelled)
                                        <x-admin.dropdown.item icon="wallet" wire:click="startPayment({{ $order->id }})">{{ __('Record payment') }}</x-admin.dropdown.item>
                                    @endif
                                    <x-admin.dropdown.separator />
                                    @foreach (OrderStatus::cases() as $statusOption)
                                        @continue($statusOption === $order->status)
                                        <x-admin.dropdown.item icon="check" wire:click="updateStatus({{ $order->id }}, '{{ $statusOption->value }}')">{{ __('Mark :status', ['status' => Str::lower($statusOption->label())]) }}</x-admin.dropdown.item>
                                    @endforeach
                                    <x-admin.dropdown.separator />
                                    <x-admin.dropdown.item icon="trash" variant="danger" wire:click="delete({{ $order->id }})" wire:confirm="{{ __('Delete order #:id? This cannot be undone.', ['id' => $order->id]) }}">{{ __('Delete') }}</x-admin.dropdown.item>
                                </x-admin.dropdown>
                            </x-admin.table.cell>
                        </x-admin.table.row>
                    @endforeach
                </x-admin.table>

                <div class="border-t border-stone-100 px-5 py-3">{{ $this->orders->links() }}</div>
            @endif
        </div>
    </x-admin.card>

    {{-- Order details --}}
    <x-admin.drawer name="order-details" :title="$this->viewingOrder ? __('Order #:id', ['id' => $this->viewingOrder->id]) : __('Order')" :description="$this->viewingOrder?->created_at->format('l, j F Y · H:i')">
        @if ($order = $this->viewingOrder)
            <div class="flex flex-col gap-6">
                <div class="flex items-center justify-between">
                    <x-admin.badge :variant="$order->status->color()" dot>{{ $order->status->label() }}</x-admin.badge>
                    <p class="text-sm text-stone-500">{{ __('Captured by') }} <span class="font-medium text-stone-800">{{ $order->user->full_name }}</span></p>
                </div>

                <section>
                    <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Customer') }}</h3>
                    @if ($order->customer)
                        <div class="flex items-center gap-3 rounded-xl px-4 py-3 ring-1 ring-stone-200/70">
                            <x-admin.avatar :name="$order->customer->name" size="sm" />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-stone-900">{{ $order->customer->name }}</p>
                                <p class="text-xs text-stone-500">{{ $order->customer->type->label() }}</p>
                            </div>
                        </div>
                    @else
                        <p class="rounded-xl px-4 py-3 text-sm text-stone-500 ring-1 ring-stone-200/70">{{ __('No customer recorded.') }}</p>
                    @endif
                </section>

                <section>
                    <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Items') }}</h3>
                    <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70">
                        @forelse ($order->items as $item)
                            <li wire:key="drawer-item-{{ $item->id }}" class="flex items-center gap-3 px-4 py-3">
                                <x-admin.product-thumbnail :product="$item->product" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-stone-900">{{ $item->product->name }} <span class="font-normal text-stone-400">#{{ $item->product_id }}</span></p>
                                    <p class="text-xs text-stone-500">{{ $item->type->label() }} · {{ __('Qty') }} {{ $item->quantity }} @if ($item->is_new) · <span class="text-brand-600">{{ __('First wearer') }}</span> @endif</p>
                                </div>
                                <p class="text-sm font-semibold text-stone-900 tabular-nums">{{ Number::currency($item->unit_price * $item->quantity) }}</p>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-stone-500">{{ __('No items on this order.') }}</li>
                        @endforelse
                    </ul>
                    <div class="mt-3 flex justify-between px-1 text-sm">
                        <span class="text-stone-500">{{ __('Total') }}</span>
                        <span class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($order->total_amount) }}</span>
                    </div>
                </section>

                @if ($hire = $order->hireDetail)
                    <section>
                        <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Hire') }}</h3>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-stone-50 p-4 text-sm ring-1 ring-stone-200/70">
                            <div><dt class="text-xs text-stone-500">{{ __('Pick up') }}</dt><dd class="font-medium text-stone-900">{{ $hire->hire_start_date->format('j M Y') }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Due back') }}</dt><dd class="font-medium text-stone-900">{{ $hire->hire_end_date->format('j M Y') }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Returned') }}</dt><dd class="font-medium text-stone-900">{{ $hire->actual_return_date?->format('j M Y') ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('ID held') }}</dt><dd class="font-medium text-stone-900">{{ $hire->id_type->label() }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Deposit') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ Number::currency($hire->security_deposit_amount) }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Refunded') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ $hire->security_deposit_refunded_amount !== null ? Number::currency($hire->security_deposit_refunded_amount) : '—' }}</dd></div>
                        </dl>
                    </section>
                @endif

                @php($payments = $this->viewingOrderPayments)
                @php($canTakePayment = $order->status !== OrderStatus::Cancelled && ((float) $payments['balance'] > 0 || (float) $payments['depositOutstanding'] > 0))

                <section>
                    <div class="mb-2 flex items-center justify-between gap-3">
                        <h3 class="text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Payments') }}</h3>
                        @if ($canTakePayment && ! $recordingPayment)
                            <x-admin.button variant="soft" size="sm" icon="plus" wire:click="startPayment({{ $order->id }})">{{ __('Record payment') }}</x-admin.button>
                        @endif
                    </div>

                    <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70">
                        @forelse ($order->transactions->concat($order->hireDetail?->transactions ?? [])->sortBy([['transaction_date', 'asc'], ['id', 'asc']]) as $transaction)
                            <li wire:key="drawer-transaction-{{ $transaction->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
                                <div class="min-w-0">
                                    <p class="truncate text-sm text-stone-800">{{ $transaction->notes ?? $transaction->type->label() }}</p>
                                    <p class="text-xs text-stone-500">
                                        {{ $transaction->transactionable_type === HireDetail::MORPH_ALIAS ? __('Deposit') : __('Payment') }} · {{ $transaction->payment_method->label() }} · {{ $transaction->transaction_date->format('j M Y') }}
                                        @if ($transaction->status !== TransactionStatus::Completed) · {{ $transaction->status->label() }} @endif
                                    </p>
                                </div>
                                <p class="text-sm font-semibold text-stone-900 tabular-nums">{{ Number::currency($transaction->amount) }}</p>
                            </li>
                        @empty
                            <li class="px-4 py-6 text-center text-sm text-stone-500">{{ __('No payments recorded.') }}</li>
                        @endforelse
                    </ul>

                    <dl class="mt-3 flex flex-col gap-1 px-1 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-stone-500">{{ __('Paid') }}</dt>
                            <dd class="font-medium text-stone-900 tabular-nums">{{ Number::currency($payments['paid']) }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-stone-500">{{ __('Balance due') }}</dt>
                            <dd @class(['font-semibold tabular-nums', 'text-amber-600' => (float) $payments['balance'] > 0, 'text-emerald-600' => (float) $payments['balance'] <= 0])>{{ Number::currency($payments['balance']) }}</dd>
                        </div>
                        @if ((float) $payments['depositOutstanding'] > 0)
                            <div class="flex justify-between">
                                <dt class="text-stone-500">{{ __('Deposit not yet received') }}</dt>
                                <dd class="font-semibold text-amber-600 tabular-nums">{{ Number::currency($payments['depositOutstanding']) }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($recordingPayment)
                        <form wire:submit="recordPayment" class="mt-4 flex flex-col gap-4 rounded-xl bg-stone-50 p-4 ring-1 ring-stone-200/70">
                            @if ((float) $payments['depositOutstanding'] > 0)
                                <x-admin.segmented wire:model.live="paymentFor" name="payment-for" :options="['balance' => __('Order balance'), 'deposit' => __('Security deposit')]" class="self-start" />
                            @endif

                            <div class="grid gap-4 sm:grid-cols-2">
                                <x-admin.field :label="__('Amount')" for="payment-amount" name="paymentAmount" required>
                                    <x-admin.input id="payment-amount" type="number" min="0" step="any" wire:model="paymentAmount" :prefix="config('app.currency')" />
                                </x-admin.field>
                                <x-admin.field :label="__('Payment method')" for="payment-method" name="paymentMethod" required>
                                    <x-admin.select id="payment-method" wire:model="paymentMethod" :options="PaymentMethod::options()" />
                                </x-admin.field>
                                <x-admin.field :label="__('Date')" for="payment-date" name="paymentDate" required>
                                    <x-admin.input id="payment-date" type="date" :max="today()->toDateString()" wire:model="paymentDate" />
                                </x-admin.field>
                                <x-admin.field :label="__('Reference')" for="payment-reference" name="paymentReference">
                                    <x-admin.input id="payment-reference" wire:model="paymentReference" :placeholder="__('Optional')" />
                                </x-admin.field>
                            </div>

                            <div class="flex justify-end gap-2">
                                <x-admin.button variant="ghost" wire:click="cancelPayment">{{ __('Cancel') }}</x-admin.button>
                                <x-admin.button type="submit">
                                    <x-admin.spinner wire:loading wire:target="recordPayment" class="size-4" />
                                    {{ __('Record payment') }}
                                </x-admin.button>
                            </div>
                        </form>
                    @endif
                </section>

                @if ($order->tasks->isNotEmpty())
                    <section>
                        <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Tasks') }}</h3>
                        <ul class="flex flex-col gap-2">
                            @foreach ($order->tasks as $task)
                                <li wire:key="drawer-task-{{ $task->id }}" class="flex items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-sm ring-1 ring-stone-200/70">
                                    <span class="truncate text-stone-800">{{ $task->title }}</span>
                                    <x-admin.badge :variant="$task->status->color()">{{ $task->status->label() }}</x-admin.badge>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>
        @endif

        <x-slot:footer>
            @if ($order = $this->viewingOrder)
                <x-admin.button variant="ghost-danger" icon="trash" class="mr-auto" wire:click="delete({{ $order->id }})" wire:confirm="{{ __('Delete order #:id? This cannot be undone.', ['id' => $order->id]) }}">{{ __('Delete') }}</x-admin.button>
                @if ($order->status !== OrderStatus::Completed)
                    <x-admin.button icon="check" wire:click="updateStatus({{ $order->id }}, '{{ OrderStatus::Completed->value }}')">{{ __('Mark completed') }}</x-admin.button>
                @endif
            @endif
        </x-slot:footer>
    </x-admin.drawer>
</div>
