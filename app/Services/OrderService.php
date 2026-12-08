<?php

namespace App\Services;

use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Captures orders, changes their status and removes them, and works out order totals.
 */
class OrderService
{
    /**
     * Captures a new order with its items, total and, when anything is rented, its rental details.
     *
     * @param  list<array{product_id: int, type: OrderItemType, quantity: int, unit_price: string|int|float, is_new: bool}>  $items
     * @param  array{id_type: IdType, rental_start_date: string, rental_end_date: string, security_deposit_amount: string|int|float}|null  $rental
     */
    public function create(User $capturedBy, OrderStatus $status, array $items, ?array $rental = null): Order
    {
        return DB::transaction(function () use ($capturedBy, $status, $items, $rental): Order {
            $order = Order::query()->create([
                'user_id' => $capturedBy->id,
                'status' => $status,
                'total_amount' => $this->totalFor($items),
            ]);

            $order->items()->createMany(array_map(fn (array $item): array => [
                'product_id' => $item['product_id'],
                'type' => $item['type'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'is_new' => $item['is_new'],
            ], $items));

            if ($rental !== null && $this->includesRental($items)) {
                $order->rentalDetail()->create($rental);
            }

            return $order;
        });
    }

    public function updateStatus(Order $order, OrderStatus $status): Order
    {
        $order->update(['status' => $status]);

        return $order;
    }

    public function delete(Order $order): void
    {
        $order->delete();
    }

    /**
     * Whether a product can be put on a new order: it must be active and have at least one in stock.
     */
    public function isOrderable(Product $product): bool
    {
        return $product->status === ProductStatus::Active && $product->quantity > 0;
    }

    /**
     * Active products whose name matches the search, or whose ID matches it exactly ("12" or "#12"). An exact ID match comes first.
     *
     * @return Collection<int, Product>
     */
    public function searchOrderableProducts(string $search, int $limit): Collection
    {
        $term = trim(ltrim(trim($search), '#'));

        if ($term === '') {
            return new Collection;
        }

        $productId = ctype_digit($term) ? (int) $term : null;

        return Product::query()
            ->with(['category', 'coverImage.media'])
            ->where('status', ProductStatus::Active)
            ->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->when($productId, fn ($query, int $productId) => $query->orWhere('id', $productId)))
            ->when($productId, fn ($query, int $productId) => $query->orderByRaw('id = ? desc', [$productId]))
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * The order total: each line's unit price times its quantity, worked out in cents to avoid rounding drift.
     *
     * @param  iterable<array{quantity: int|string, unit_price: string|int|float|null}>  $items
     */
    public function totalFor(iterable $items): string
    {
        $totalInCents = 0;

        foreach ($items as $item) {
            $totalInCents += (int) round((float) $item['unit_price'] * 100) * (int) $item['quantity'];
        }

        return number_format($totalInCents / 100, 2, '.', '');
    }

    /**
     * @param  iterable<array{type: OrderItemType|string}>  $items
     */
    public function includesRental(iterable $items): bool
    {
        foreach ($items as $item) {
            $type = $item['type'] instanceof OrderItemType ? $item['type'] : OrderItemType::tryFrom((string) $item['type']);

            if ($type === OrderItemType::Rental) {
                return true;
            }
        }

        return false;
    }

    /**
     * Order counts per status, plus the overall count under the '' key.
     *
     * @return array<string, int>
     */
    public function countsByStatus(): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $countsByStatus = ['' => (int) $counts->sum()];

        foreach (OrderStatus::cases() as $status) {
            $countsByStatus[$status->value] = (int) ($counts[$status->value] ?? 0);
        }

        return $countsByStatus;
    }
}
