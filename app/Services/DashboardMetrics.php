<?php

namespace App\Services;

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
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * The figures and lists shown on the dashboard.
 */
class DashboardMetrics
{
    /**
     * Headline numbers, comparing this month with last month.
     *
     * @return array{revenue: float, revenueTrend: float|null, orders: int, ordersTrend: float|null, activeRentals: int, overdueRentals: int, customers: int, newCustomers: int}
     */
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
     * Daily completed income and expenses over the last `$days` days, today included.
     *
     * @return array{labels: list<string>, income: list<float>, expenses: list<float>, totalIncome: float, totalExpenses: float}
     */
    public function cashFlow(int $days): array
    {
        $start = today()->subDays($days - 1);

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
     * Percentage of active products that are currently rented out.
     *
     * @param  list<array{location: string, label: string, value: int}>  $inventoryByLocation
     */
    public function utilisation(array $inventoryByLocation): float
    {
        $total = array_sum(array_column($inventoryByLocation, 'value'));
        $rentedOut = collect($inventoryByLocation)->firstWhere('location', ProductLocation::RentedOut->value)['value'] ?? 0;

        return $total > 0 ? $rentedOut / $total * 100 : 0.0;
    }

    /**
     * @return list<array{label: string, value: int}>
     */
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
    public function recentOrders(int $limit = 6): Collection
    {
        return Order::query()->with('user')->withCount('items')->latest()->latest('id')->limit($limit)->get();
    }

    /**
     * Rentals still out, soonest (or most overdue) return first.
     *
     * @return Collection<int, RentalDetail>
     */
    public function upcomingReturns(int $limit = 5): Collection
    {
        return RentalDetail::query()
            ->whereNull('actual_return_date')
            ->orderBy('rental_end_date')
            ->limit($limit)
            ->get();
    }

    /**
     * Open tasks with a due date, earliest first.
     *
     * @return Collection<int, Task>
     */
    public function dueTasks(int $limit = 5): Collection
    {
        return Task::query()
            ->with('assignee')
            ->where('is_archived', false)
            ->where('status', '!=', TaskStatus::Done)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->limit($limit)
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
}
