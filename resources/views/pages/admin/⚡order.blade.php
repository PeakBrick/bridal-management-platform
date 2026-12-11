<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Models\HireDetail;
use App\Models\Order;
use App\Services\MeasurementService;
use App\Services\OrderService;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    public Order $order;

    /**
     * Whether the payment form is open.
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

    /**
     * Opening the page with ?payment=1 (the orders list's "Record payment" action) opens the payment form straight away.
     */
    public function mount(Order $order): void
    {
        $this->order = $order;

        if (request()->boolean('payment') && $this->canTakePayment) {
            $this->startPayment();
        }
    }

    public function render(): mixed
    {
        return $this->view()->title(__('Order #:id', ['id' => $this->order->id]));
    }

    #[Computed]
    public function details(): Order
    {
        return $this->order->load([
            'user',
            'customer',
            'items' => fn ($query) => $query->withCount('measurementSets'),
            'items.product.coverImage.media',
            'items.product.category.measurementTemplate',
            'hireDetail.transactions',
            'transactions',
            'tasks',
        ]);
    }

    /**
     * What has been paid, what is still owed and any security deposit not yet received.
     *
     * @return array{paid: string, balance: string, depositOutstanding: string}
     */
    #[Computed]
    public function payments(): array
    {
        $orderService = app(OrderService::class);
        $order = $this->details;

        return [
            'paid' => $orderService->amountPaid($order),
            'balance' => $orderService->balanceDue($order),
            'depositOutstanding' => $orderService->depositOutstanding($order),
        ];
    }

    #[Computed]
    public function canTakePayment(): bool
    {
        return $this->order->status !== OrderStatus::Cancelled
            && ((float) $this->payments['balance'] > 0 || (float) $this->payments['depositOutstanding'] > 0);
    }

    /**
     * Keeps each item's measured count current after measurements are taken or deleted.
     */
    #[On('measurements-updated')]
    public function refreshOrder(): void
    {
        unset($this->details);
    }

    /**
     * Opens the payment form, ready to take the balance (or, once that is paid, the outstanding deposit).
     */
    public function startPayment(): void
    {
        $payments = $this->payments;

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
        $order = $this->order->fresh('hireDetail');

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
        $this->refreshAll();

        $this->dispatch('toast', message: __('Payment recorded on order #:id.', ['id' => $order->id]), variant: 'success');
    }

    public function updateStatus(string $status, OrderService $orderService): void
    {
        validator(['status' => $status], ['status' => ['required', Rule::enum(OrderStatus::class)]])->validate();

        $this->order = $orderService->updateStatus($this->order, OrderStatus::from($status));

        if ($this->order->status === OrderStatus::Cancelled) {
            $this->recordingPayment = false;
        }

        $this->refreshAll();

        $this->dispatch('toast', message: __('Order #:id marked as :status.', ['id' => $this->order->id, 'status' => Str::lower($this->order->status->label())]), variant: 'success');
    }

    public function delete(OrderService $orderService): void
    {
        $orderService->delete($this->order);

        session()->flash('toast', ['message' => __('Order #:id deleted.', ['id' => $this->order->id]), 'variant' => 'success']);

        $this->redirectRoute('admin.orders', navigate: true);
    }

    /**
     * What is outstanding for the given purpose: 'balance' or 'deposit'.
     */
    private function outstandingFor(string $paymentFor): string
    {
        return $paymentFor === 'deposit' ? $this->payments['depositOutstanding'] : $this->payments['balance'];
    }

    private function refreshAll(): void
    {
        $this->order->unsetRelations();
        unset($this->details, $this->payments, $this->canTakePayment);
    }
};
?>

@php($order = $this->details)
@php($payments = $this->payments)

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Order #:id', ['id' => $order->id])" :description="$order->created_at->format('l, j F Y · H:i')">
        <x-slot:breadcrumbs>
            <x-admin.breadcrumbs :items="[__('Dashboard') => route('admin.dashboard'), __('Orders') => route('admin.orders'), __('Order #:id', ['id' => $order->id]) => null]" />
        </x-slot:breadcrumbs>

        <x-admin.button variant="secondary" icon="chevron-left" :href="route('admin.orders')" wire:navigate>{{ __('All orders') }}</x-admin.button>

        <x-admin.dropdown>
            <x-slot:trigger>
                <x-admin.button variant="secondary" icon="ellipsis">{{ __('Actions') }}</x-admin.button>
            </x-slot:trigger>

            @foreach (OrderStatus::cases() as $statusOption)
                @continue($statusOption === $order->status)
                <x-admin.dropdown.item icon="check" wire:click="updateStatus('{{ $statusOption->value }}')">{{ __('Mark :status', ['status' => Str::lower($statusOption->label())]) }}</x-admin.dropdown.item>
            @endforeach
            <x-admin.dropdown.separator />
            <x-admin.dropdown.item icon="trash" variant="danger" wire:click="delete" wire:confirm="{{ __('Delete order #:id? This cannot be undone.', ['id' => $order->id]) }}">{{ __('Delete order') }}</x-admin.dropdown.item>
        </x-admin.dropdown>

        @if ($order->status !== OrderStatus::Completed && $order->status !== OrderStatus::Cancelled)
            <x-admin.button icon="check" wire:click="updateStatus('{{ OrderStatus::Completed->value }}')">{{ __('Mark completed') }}</x-admin.button>
        @endif
    </x-admin.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="flex flex-col gap-6 lg:col-span-2">
            <x-admin.card :title="__('Items')" :description="trans_choice(':count item|:count items', $order->items->count())" :padding="false">
                <ul class="mt-4 divide-y divide-stone-100 border-t border-stone-100">
                    @forelse ($order->items as $item)
                        @php($isMeasurable = $item->measurement_sets_count > 0 || app(MeasurementService::class)->templateFor($item) !== null)
                        <li wire:key="order-item-{{ $item->id }}" x-data="{ expanded: false }">
                            <div class="flex items-center gap-3 px-5 py-3.5">
                                <x-admin.product-thumbnail :product="$item->product" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-stone-900"><a href="{{ route('admin.products.show', $item->product) }}" wire:navigate class="hover:text-brand-600 hover:underline">{{ $item->product->name }}</a> <span class="font-normal text-stone-400">#{{ $item->product_id }}</span></p>
                                    <p class="text-xs text-stone-500">{{ $item->type->label() }} · {{ __('Qty') }} {{ $item->quantity }} · {{ Number::currency($item->unit_price) }} {{ __('each') }} @if ($item->is_new) · <span class="text-brand-600">{{ __('First wearer') }}</span> @endif</p>
                                    @if ($isMeasurable)
                                        <button type="button" x-on:click="expanded = ! expanded" x-bind:aria-expanded="expanded" aria-controls="order-item-measurements-{{ $item->id }}" class="mt-1 inline-flex items-center gap-1 rounded text-xs font-medium text-brand-600 hover:text-brand-700 focus-visible:outline-2 focus-visible:outline-brand-500">
                                            <x-admin.icon name="sliders" class="size-3.5" />
                                            {{ __(':taken of :quantity measured', ['taken' => $item->measurement_sets_count, 'quantity' => $item->quantity]) }}
                                            <x-admin.icon name="chevron-down" class="size-3.5 transition-transform" x-bind:class="expanded && 'rotate-180'" />
                                        </button>
                                    @endif
                                </div>
                                <p class="text-sm font-semibold text-stone-900 tabular-nums">{{ Number::currency($item->unit_price * $item->quantity) }}</p>
                            </div>

                            @if ($isMeasurable)
                                <div id="order-item-measurements-{{ $item->id }}" x-show="expanded" x-collapse x-cloak class="border-t border-stone-100 bg-stone-50 px-5 py-4">
                                    <livewire:order-item-measurements :order-item="$item" :wire:key="'order-item-measurements-'.$item->id" />
                                </div>
                            @endif
                        </li>
                    @empty
                        <li class="px-5 py-6 text-center text-sm text-stone-500">{{ __('No items on this order.') }}</li>
                    @endforelse
                </ul>

                <x-slot:footer>
                    <div class="flex justify-between text-sm">
                        <span class="text-stone-500">{{ __('Total') }}</span>
                        <span class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($order->total_amount) }}</span>
                    </div>
                </x-slot:footer>
            </x-admin.card>

            <x-admin.card :title="__('Payments')">
                @if ($this->canTakePayment && ! $recordingPayment)
                    <x-slot:actions>
                        <x-admin.button variant="soft" size="sm" icon="plus" wire:click="startPayment">{{ __('Record payment') }}</x-admin.button>
                    </x-slot:actions>
                @endif

                <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70">
                    @forelse ($order->transactions->concat($order->hireDetail?->transactions ?? [])->sortBy([['transaction_date', 'asc'], ['id', 'asc']]) as $transaction)
                        <li wire:key="order-transaction-{{ $transaction->id }}" class="flex items-center justify-between gap-3 px-4 py-3">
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
            </x-admin.card>
        </div>

        <div class="flex flex-col gap-6">
            <x-admin.card :title="__('Summary')">
                <dl class="flex flex-col gap-3 text-sm">
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-stone-500">{{ __('Status') }}</dt>
                        <dd><x-admin.badge :variant="$order->status->color()" dot>{{ $order->status->label() }}</x-admin.badge></dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-stone-500">{{ __('Type') }}</dt>
                        <dd>
                            @if ($order->hireDetail)
                                <x-admin.badge variant="brand" icon="rotate-ccw">{{ __('Hire') }}</x-admin.badge>
                            @else
                                <x-admin.badge icon="shopping-bag">{{ __('Sale') }}</x-admin.badge>
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <dt class="text-stone-500">{{ __('Captured by') }}</dt>
                        <dd class="flex items-center gap-2 font-medium text-stone-900">
                            <x-admin.avatar :name="$order->user->full_name" size="xs" />
                            {{ $order->user->full_name }}
                        </dd>
                    </div>
                </dl>
            </x-admin.card>

            <x-admin.card :title="__('Customer')">
                @if ($order->customer)
                    <div class="flex items-center gap-3">
                        <x-admin.avatar :name="$order->customer->name" size="sm" />
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-stone-900">{{ $order->customer->name }}</p>
                            <p class="text-xs text-stone-500">{{ $order->customer->type->label() }}</p>
                        </div>
                    </div>
                @else
                    <p class="text-sm text-stone-500">{{ __('No customer recorded.') }}</p>
                @endif
            </x-admin.card>

            @if ($hire = $order->hireDetail)
                <x-admin.card :title="__('Hire')">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        <div><dt class="text-xs text-stone-500">{{ __('Pick up') }}</dt><dd class="font-medium text-stone-900">{{ $hire->hire_start_date->format('j M Y') }}</dd></div>
                        <div><dt class="text-xs text-stone-500">{{ __('Due back') }}</dt><dd class="font-medium text-stone-900">{{ $hire->hire_end_date->format('j M Y') }}</dd></div>
                        <div><dt class="text-xs text-stone-500">{{ __('Returned') }}</dt><dd class="font-medium text-stone-900">{{ $hire->actual_return_date?->format('j M Y') ?? '—' }}</dd></div>
                        <div><dt class="text-xs text-stone-500">{{ __('ID held') }}</dt><dd class="font-medium text-stone-900">{{ $hire->id_type->label() }}</dd></div>
                        <div><dt class="text-xs text-stone-500">{{ __('Deposit') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ Number::currency($hire->security_deposit_amount) }}</dd></div>
                        <div><dt class="text-xs text-stone-500">{{ __('Refunded') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ $hire->security_deposit_refunded_amount !== null ? Number::currency($hire->security_deposit_refunded_amount) : '—' }}</dd></div>
                    </dl>
                </x-admin.card>
            @endif

            @if ($order->tasks->isNotEmpty())
                <x-admin.card :title="__('Tasks')">
                    <ul class="flex flex-col gap-2">
                        @foreach ($order->tasks as $task)
                            <li wire:key="order-task-{{ $task->id }}" class="flex items-center justify-between gap-3 rounded-xl px-4 py-2.5 text-sm ring-1 ring-stone-200/70">
                                <span class="truncate text-stone-800">{{ $task->title }}</span>
                                <x-admin.badge :variant="$task->status->color()">{{ $task->status->label() }}</x-admin.badge>
                            </li>
                        @endforeach
                    </ul>
                </x-admin.card>
            @endif
        </div>
    </div>

    <livewire:measurement-set-form :order="$order" />
</div>
