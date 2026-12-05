<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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
            ->with(['user', 'rentalDetail'])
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
        $counts = Order::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $statusCounts = ['' => (int) $counts->sum()];

        foreach (OrderStatus::cases() as $status) {
            $statusCounts[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $statusCounts;
    }

    #[Computed]
    public function viewingOrder(): ?Order
    {
        return $this->viewingOrderId
            ? Order::query()->with(['user', 'items.product', 'rentalDetail', 'tasks'])->find($this->viewingOrderId)
            : null;
    }

    public function showOrder(int $orderId): void
    {
        $this->viewingOrderId = $orderId;
        unset($this->viewingOrder);

        $this->dispatch('open-modal', name: 'order-details');
    }

    public function updateStatus(int $orderId, string $status): void
    {
        validator(['status' => $status], ['status' => ['required', Rule::enum(OrderStatus::class)]])->validate();

        $order = Order::query()->findOrFail($orderId);
        $order->update(['status' => $status]);

        unset($this->statusCounts, $this->viewingOrder);

        $this->dispatch('toast', message: __('Order #:id marked as :status.', ['id' => $order->id, 'status' => Str::lower($order->status->label())]), variant: 'success');
    }

    public function delete(int $orderId): void
    {
        Order::query()->findOrFail($orderId)->delete();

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
    </x-admin.page-header>

    <x-admin.card :padding="false">
        <div class="flex flex-col gap-4 p-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="-mx-1 overflow-x-auto px-1 scrollbar-thin">
                <x-admin.segmented
                    wire:model.live="status"
                    :options="['' => __('All').' · '.$this->statusCounts['']] + collect(\App\Enums\OrderStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label().' · '.$this->statusCounts[$case->value]])->all()"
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
                                @if ($order->rentalDetail)
                                    <x-admin.badge variant="brand" icon="rotate-ccw">{{ __('Rental') }}</x-admin.badge>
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
                                    <x-admin.dropdown.separator />
                                    @foreach (\App\Enums\OrderStatus::cases() as $statusOption)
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
                    <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Items') }}</h3>
                    <ul class="divide-y divide-stone-100 rounded-xl ring-1 ring-stone-200/70">
                        @forelse ($order->items as $item)
                            <li wire:key="drawer-item-{{ $item->id }}" class="flex items-center gap-3 px-4 py-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-brand-50 text-brand-600"><x-admin.icon name="shirt" class="size-4" /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-stone-900">{{ $item->product->name }}</p>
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

                @if ($rental = $order->rentalDetail)
                    <section>
                        <h3 class="mb-2 text-xs font-semibold tracking-wide text-stone-400 uppercase">{{ __('Rental') }}</h3>
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 rounded-xl bg-stone-50 p-4 text-sm ring-1 ring-stone-200/70">
                            <div><dt class="text-xs text-stone-500">{{ __('Pick up') }}</dt><dd class="font-medium text-stone-900">{{ $rental->rental_start_date->format('j M Y') }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Due back') }}</dt><dd class="font-medium text-stone-900">{{ $rental->rental_end_date->format('j M Y') }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Returned') }}</dt><dd class="font-medium text-stone-900">{{ $rental->actual_return_date?->format('j M Y') ?? '—' }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('ID held') }}</dt><dd class="font-medium text-stone-900">{{ $rental->id_type->label() }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Deposit') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ Number::currency($rental->security_deposit_amount) }}</dd></div>
                            <div><dt class="text-xs text-stone-500">{{ __('Refunded') }}</dt><dd class="font-medium text-stone-900 tabular-nums">{{ $rental->security_deposit_refunded_amount !== null ? Number::currency($rental->security_deposit_refunded_amount) : '—' }}</dd></div>
                        </dl>
                    </section>
                @endif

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
                @if ($order->status !== \App\Enums\OrderStatus::Completed)
                    <x-admin.button icon="check" wire:click="updateStatus({{ $order->id }}, '{{ \App\Enums\OrderStatus::Completed->value }}')">{{ __('Mark completed') }}</x-admin.button>
                @endif
            @endif
        </x-slot:footer>
    </x-admin.drawer>
</div>
