<?php

use App\Enums\OrderStatus;
use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use App\Enums\TaskStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalDetail;
use App\Models\Task;
use App\Models\Transaction;
use Illuminate\Database\Eloquent\Collection;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Dashboard')] class extends Component {
    /**
     * Cash-flow chart ranges, in days.
     *
     * @var array<string, string>
     */
    public const array RANGES = ['7' => '7 days', '14' => '14 days', '30' => '30 days'];

    #[Url]
    public string $range = '14';

    public function rangeInDays(): int
    {
        return array_key_exists($this->range, self::RANGES) ? (int) $this->range : 14;
    }

    /**
     * Headline numbers for the stat cards, comparing this month with last month.
     *
     * @return array{revenue: float, revenueTrend: float|null, orders: int, ordersTrend: float|null, activeRentals: int, overdueRentals: int, customers: int, newCustomers: int}
     */
    #[Computed]
    public function stats(): array
    {
        $thisMonth = now()->startOfMonth();
        $lastMonth = now()->subMonthNoOverflow()->startOfMonth();

        $revenueThisMonth = $this->incomeBetween($thisMonth, now()->endOfDay());
        $revenueLastMonth = $this->incomeBetween($lastMonth, $lastMonth->endOfMonth());

        $ordersThisMonth = Order::query()->where('created_at', '>=', $thisMonth)->count();
        $ordersLastMonth = Order::query()->whereBetween('created_at', [$lastMonth, $lastMonth->endOfMonth()])->count();

        $openRentals = RentalDetail::query()->whereNull('actual_return_date');

        return [
            'revenue' => $revenueThisMonth,
            'revenueTrend' => $this->percentChange($revenueThisMonth, $revenueLastMonth),
            'orders' => $ordersThisMonth,
            'ordersTrend' => $this->percentChange($ordersThisMonth, $ordersLastMonth),
            'activeRentals' => (clone $openRentals)->whereDate('rental_start_date', '<=', today())->count(),
            'overdueRentals' => (clone $openRentals)->whereDate('rental_end_date', '<', today())->count(),
            'customers' => Customer::query()->count(),
            'newCustomers' => Customer::query()->where('created_at', '>=', $thisMonth)->count(),
        ];
    }

    /**
     * Daily completed income and expenses for the selected range.
     *
     * @return array{labels: list<string>, income: list<float>, expenses: list<float>, totalIncome: float, totalExpenses: float}
     */
    #[Computed]
    public function cashFlow(): array
    {
        $start = today()->subDays($this->rangeInDays() - 1);

        $totals = Transaction::query()
            ->where('status', TransactionStatus::Completed)
            ->where('transaction_date', '>=', $start)
            ->selectRaw('date(transaction_date) as day, type, sum(amount) as total')
            ->groupByRaw('date(transaction_date), type')
            ->toBase()
            ->get()
            ->groupBy('type')
            ->map(fn ($rows) => $rows->mapWithKeys(fn (object $row): array => [Carbon::parse($row->day)->toDateString() => (float) $row->total]));

        $labels = $income = $expenses = [];

        for ($day = $start; $day->lte(today()); $day = $day->addDay()) {
            $labels[] = $day->format('j M');
            $income[] = $totals->get(TransactionType::Income->value)?->get($day->toDateString()) ?? 0.0;
            $expenses[] = $totals->get(TransactionType::Expense->value)?->get($day->toDateString()) ?? 0.0;
        }

        return [
            'labels' => $labels,
            'income' => $income,
            'expenses' => $expenses,
            'totalIncome' => array_sum($income),
            'totalExpenses' => array_sum($expenses),
        ];
    }

    /**
     * Active products grouped by where they currently are.
     *
     * @return list<array{location: string, label: string, value: int}>
     */
    #[Computed]
    public function inventoryByLocation(): array
    {
        $counts = Product::query()
            ->where('status', ProductStatus::Active)
            ->selectRaw('current_location, count(*) as aggregate')
            ->groupBy('current_location')
            ->pluck('aggregate', 'current_location');

        return array_map(fn (ProductLocation $location): array => [
            'location' => $location->value,
            'label' => $location->label(),
            'value' => (int) ($counts[$location->value] ?? 0),
        ], ProductLocation::cases());
    }

    /**
     * Share of active products that are currently rented out.
     */
    #[Computed]
    public function utilisation(): float
    {
        $total = array_sum(array_column($this->inventoryByLocation, 'value'));
        $rentedOut = collect($this->inventoryByLocation)->firstWhere('location', ProductLocation::RentedOut->value)['value'] ?? 0;

        return $total > 0 ? $rentedOut / $total * 100 : 0.0;
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    #[Computed]
    public function ordersByStatus(): array
    {
        $counts = Order::query()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return array_map(fn (OrderStatus $status): array => [
            'label' => $status->label(),
            'value' => (int) ($counts[$status->value] ?? 0),
        ], OrderStatus::cases());
    }

    /**
     * @return Collection<int, Order>
     */
    #[Computed]
    public function recentOrders(): Collection
    {
        return Order::query()->with('user')->withCount('items')->latest()->latest('id')->limit(6)->get();
    }

    /**
     * Rentals still out, soonest (or most overdue) return first.
     *
     * @return Collection<int, RentalDetail>
     */
    #[Computed]
    public function upcomingReturns(): Collection
    {
        return RentalDetail::query()
            ->whereNull('actual_return_date')
            ->orderBy('rental_end_date')
            ->limit(5)
            ->get();
    }

    /**
     * Open tasks with a due date, earliest first.
     *
     * @return Collection<int, Task>
     */
    #[Computed]
    public function dueTasks(): Collection
    {
        return Task::query()
            ->with('assignee')
            ->where('is_archived', false)
            ->where('status', '!=', TaskStatus::Done)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->limit(5)
            ->get();
    }

    private function incomeBetween(CarbonInterface $from, CarbonInterface $to): float
    {
        return (float) Transaction::query()
            ->where('type', TransactionType::Income)
            ->where('status', TransactionStatus::Completed)
            ->whereBetween('transaction_date', [$from, $to])
            ->sum('amount');
    }

    private function percentChange(float|int $current, float|int $previous): ?float
    {
        return $previous > 0 ? ($current - $previous) / $previous * 100 : null;
    }
};
?>

<div class="flex flex-col gap-6">
    <x-admin.page-header :title="__('Dashboard')" :description="__('Here is how the boutique is doing this month.')">
        <x-admin.button variant="secondary" icon="wallet" :href="route('admin.transactions')" wire:navigate>{{ __('Record payment') }}</x-admin.button>
        <x-admin.button icon="plus" :href="route('admin.products')" wire:navigate>{{ __('Add product') }}</x-admin.button>
    </x-admin.page-header>

    {{-- Headline stats --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat-card highlight :label="__('Revenue this month')" :value="Number::currency($this->stats['revenue'], precision: 0)" icon="wallet" :trend="$this->stats['revenueTrend']" />
        <x-admin.stat-card :label="__('Orders this month')" :value="Number::format($this->stats['orders'])" icon="shopping-bag" :trend="$this->stats['ordersTrend']" />
        <x-admin.stat-card :label="__('Active rentals')" :value="Number::format($this->stats['activeRentals'])" icon="rotate-ccw">
            @if ($this->stats['overdueRentals'] > 0)
                <x-admin.badge variant="danger" dot class="absolute right-5 bottom-5">{{ __(':count overdue', ['count' => $this->stats['overdueRentals']]) }}</x-admin.badge>
            @endif
        </x-admin.stat-card>
        <x-admin.stat-card :label="__('Customers')" :value="Number::format($this->stats['customers'])" icon="users">
            <p class="absolute right-5 bottom-5 text-xs text-stone-500">
                <span class="font-semibold text-emerald-600">+{{ $this->stats['newCustomers'] }}</span> {{ __('this month') }}
            </p>
        </x-admin.stat-card>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        {{-- Cash flow --}}
        <x-admin.card :title="__('Cash flow')" class="xl:col-span-2">
            <x-slot:actions>
                <x-admin.segmented wire:model.live="range" :options="$this::RANGES" />
            </x-slot:actions>

            <div class="mb-5 flex flex-wrap gap-x-8 gap-y-2">
                <div>
                    <p class="text-xs text-stone-500">{{ __('Income') }}</p>
                    <p class="text-lg font-semibold text-stone-900 tabular-nums">{{ Number::currency($this->cashFlow['totalIncome'], precision: 0) }}</p>
                </div>
                <div>
                    <p class="text-xs text-stone-500">{{ __('Expenses') }}</p>
                    <p class="text-lg font-semibold text-stone-900 tabular-nums">{{ Number::currency($this->cashFlow['totalExpenses'], precision: 0) }}</p>
                </div>
                <div>
                    <p class="text-xs text-stone-500">{{ __('Net') }}</p>
                    @php($net = $this->cashFlow['totalIncome'] - $this->cashFlow['totalExpenses'])
                    <p @class(['text-lg font-semibold tabular-nums', 'text-emerald-600' => $net >= 0, 'text-rose-600' => $net < 0])>{{ Number::currency($net, precision: 0) }}</p>
                </div>
            </div>

            <div wire:loading.class="opacity-50" wire:target="range" class="transition-opacity">
                <x-admin.line-chart
                    wire:key="cash-flow-{{ $range }}"
                    :labels="$this->cashFlow['labels']"
                    :series="[
                        ['name' => __('Income'), 'values' => $this->cashFlow['income']],
                        ['name' => __('Expenses'), 'values' => $this->cashFlow['expenses'], 'dashed' => true],
                    ]"
                    :currency="config('app.currency')"
                />
            </div>
        </x-admin.card>

        {{-- Utilisation --}}
        <x-admin.card :title="__('Rental utilisation')" :description="__('Active pieces currently rented out')">
            <div class="flex h-full flex-col justify-between gap-6">
                <x-admin.gauge :value="$this->utilisation" :label="__('Rental utilisation')" :caption="__('of active inventory')" class="mt-4" />

                <div class="grid grid-cols-2 divide-x divide-brand-200/60 rounded-xl bg-brand-50 text-center ring-1 ring-brand-100">
                    @foreach (collect($this->inventoryByLocation)->whereIn('location', [ProductLocation::InStore->value, ProductLocation::RentedOut->value]) as $location)
                        <div class="px-3 py-3" wire:key="utilisation-{{ $location['label'] }}">
                            <p class="text-xs text-stone-500">{{ $location['label'] }}</p>
                            <p class="text-base font-semibold text-stone-900 tabular-nums">{{ Number::format($location['value']) }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-admin.card>
    </div>

    <div class="grid gap-6 lg:grid-cols-2 xl:grid-cols-3">
        <x-admin.card :title="__('Inventory by location')">
            <x-slot:actions>
                <x-admin.button variant="ghost" size="sm" :href="route('admin.products')" wire:navigate>{{ __('See all') }}</x-admin.button>
            </x-slot:actions>

            <x-admin.donut-chart
                :segments="$this->inventoryByLocation"
                :label="__('Active pieces')"
            />
        </x-admin.card>

        <x-admin.card :title="__('Orders by status')">
            <x-slot:actions>
                <x-admin.button variant="ghost" size="sm" :href="route('admin.orders')" wire:navigate>{{ __('See all') }}</x-admin.button>
            </x-slot:actions>

            <x-admin.bar-list :items="$this->ordersByStatus" />
        </x-admin.card>

        <x-admin.card :title="__('Due back soon')" class="lg:col-span-2 xl:col-span-1" :padding="false">
            <ul class="divide-y divide-stone-100">
                @forelse ($this->upcomingReturns as $rental)
                    @php($isOverdue = $rental->rental_end_date->isPast() && ! $rental->rental_end_date->isToday())
                    <li wire:key="return-{{ $rental->id }}" class="flex items-center gap-3 px-5 py-3">
                        <span @class(['grid size-9 shrink-0 place-items-center rounded-xl', 'bg-rose-50 text-rose-600' => $isOverdue, 'bg-brand-50 text-brand-600' => ! $isOverdue])>
                            <x-admin.icon name="calendar" class="size-4" />
                        </span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium text-stone-900">{{ __('Order #:id', ['id' => $rental->order_id]) }}</p>
                            <p class="text-xs text-stone-500">{{ __('Deposit') }} {{ Number::currency($rental->security_deposit_amount, precision: 0) }}</p>
                        </div>
                        <div class="text-right">
                            <p @class(['text-sm font-medium tabular-nums', 'text-rose-600' => $isOverdue, 'text-stone-900' => ! $isOverdue])>{{ $rental->rental_end_date->format('j M') }}</p>
                            <p class="text-xs text-stone-500">{{ $rental->rental_end_date->diffForHumans() }}</p>
                        </div>
                    </li>
                @empty
                    <li><x-admin.empty-state icon="rotate-ccw" :title="__('Nothing out right now')" :description="__('Rentals waiting to come back will show up here.')" /></li>
                @endforelse
            </ul>
        </x-admin.card>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-admin.card :title="__('Recent orders')" class="xl:col-span-2" :padding="false">
            <x-slot:actions>
                <x-admin.button variant="ghost" size="sm" icon-trailing="chevron-right" :href="route('admin.orders')" wire:navigate>{{ __('View all') }}</x-admin.button>
            </x-slot:actions>

            <div class="mt-4">
                @if ($this->recentOrders->isEmpty())
                    <x-admin.empty-state icon="shopping-bag" :title="__('No orders yet')" :description="__('New orders will appear here as soon as they are captured.')" />
                @else
                    <x-admin.table>
                        <x-slot:head>
                            <x-admin.table.heading>{{ __('Order') }}</x-admin.table.heading>
                            <x-admin.table.heading>{{ __('Captured by') }}</x-admin.table.heading>
                            <x-admin.table.heading>{{ __('Items') }}</x-admin.table.heading>
                            <x-admin.table.heading>{{ __('Status') }}</x-admin.table.heading>
                            <x-admin.table.heading align="right">{{ __('Total') }}</x-admin.table.heading>
                        </x-slot:head>

                        @foreach ($this->recentOrders as $order)
                            <x-admin.table.row wire:key="recent-order-{{ $order->id }}">
                                <x-admin.table.cell>
                                    <p class="font-medium text-stone-900">#{{ $order->id }}</p>
                                    <p class="text-xs text-stone-500">{{ $order->created_at->format('j M, H:i') }}</p>
                                </x-admin.table.cell>
                                <x-admin.table.cell>
                                    <div class="flex items-center gap-2.5">
                                        <x-admin.avatar :name="$order->user->full_name" size="xs" />
                                        {{ $order->user->full_name }}
                                    </div>
                                </x-admin.table.cell>
                                <x-admin.table.cell class="tabular-nums">{{ $order->items_count }}</x-admin.table.cell>
                                <x-admin.table.cell><x-admin.badge :variant="$order->status->color()" dot>{{ $order->status->label() }}</x-admin.badge></x-admin.table.cell>
                                <x-admin.table.cell align="right" class="font-semibold text-stone-900 tabular-nums">{{ Number::currency($order->total_amount, precision: 0) }}</x-admin.table.cell>
                            </x-admin.table.row>
                        @endforeach
                    </x-admin.table>
                @endif
            </div>
        </x-admin.card>

        <x-admin.card :title="__('Upcoming tasks')" :padding="false">
            <x-slot:actions>
                <x-admin.button variant="ghost" size="sm" :href="route('admin.tasks')" wire:navigate>{{ __('Board') }}</x-admin.button>
            </x-slot:actions>

            <ul class="mt-2 divide-y divide-stone-100">
                @forelse ($this->dueTasks as $task)
                    <li wire:key="due-task-{{ $task->id }}" class="flex items-start gap-3 px-5 py-3">
                        <x-admin.avatar :name="$task->assignee->full_name" size="sm" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-stone-900">{{ $task->title }}</p>
                            <p @class(['text-xs', 'text-rose-600' => $task->due_date->isPast() && ! $task->due_date->isToday(), 'text-stone-500' => ! $task->due_date->isPast() || $task->due_date->isToday()])>
                                {{ __('Due') }} {{ $task->due_date->isToday() ? __('today') : $task->due_date->format('j M') }}
                            </p>
                        </div>
                        <x-admin.badge :variant="$task->priority->color()">{{ $task->priority->label() }}</x-admin.badge>
                    </li>
                @empty
                    <li><x-admin.empty-state icon="check-circle" :title="__('All caught up')" :description="__('No open tasks with a due date.')" /></li>
                @endforelse
            </ul>
        </x-admin.card>
    </div>
</div>
