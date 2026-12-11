<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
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

    public function updateStatus(int $orderId, string $status, OrderService $orderService): void
    {
        validator(['status' => $status], ['status' => ['required', Rule::enum(OrderStatus::class)]])->validate();

        $order = $orderService->updateStatus(Order::query()->findOrFail($orderId), OrderStatus::from($status));

        unset($this->statusCounts, $this->orders);

        $this->dispatch('toast', message: __('Order #:id marked as :status.', ['id' => $order->id, 'status' => Str::lower($order->status->label())]), variant: 'success');
    }

    public function delete(int $orderId, OrderService $orderService): void
    {
        $orderService->delete(Order::query()->findOrFail($orderId));

        unset($this->statusCounts, $this->orders);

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
                                <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="font-semibold text-stone-900 hover:text-brand-600">#{{ $order->id }}</a>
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

                                    <x-admin.dropdown.item icon="receipt" :href="route('admin.orders.show', $order)" wire:navigate>{{ __('View details') }}</x-admin.dropdown.item>
                                    @if ($order->status !== OrderStatus::Cancelled)
                                        <x-admin.dropdown.item icon="wallet" :href="route('admin.orders.show', [$order, 'payment' => 1])" wire:navigate>{{ __('Record payment') }}</x-admin.dropdown.item>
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

</div>
