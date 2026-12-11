<?php

namespace App\Services;

use App\Enums\CustomerType;
use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Customer;
use App\Models\HireDetail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Captures orders, changes their status and removes them, and works out order totals.
 */
class OrderService
{
    public function __construct(private CustomerService $customerService) {}

    /**
     * Captures a new order for the customer with its items, total and, when anything is hired, its hire details.
     * Any payment taken, and a security deposit received, are recorded as separate income transactions.
     *
     * @param  list<array{product_id: int, type: OrderItemType, quantity: int, unit_price: string|int|float, is_new?: bool}>  $items
     * @param  array{id_type: IdType, hire_start_date: string, hire_end_date: string, security_deposit_amount: string|int|float}|null  $hire
     * @param  array{payment_method: PaymentMethod, amount: string|int|float, deposit: string|int|float, reference: string|null}|null  $payment
     */
    public function create(User $capturedBy, Customer $customer, OrderStatus $status, array $items, ?array $hire = null, ?array $payment = null): Order
    {
        return DB::transaction(function () use ($capturedBy, $customer, $status, $items, $hire, $payment): Order {
            $order = Order::query()->create([
                'user_id' => $capturedBy->id,
                'customer_id' => $customer->id,
                'status' => $status,
                'total_amount' => $this->totalFor($items),
            ]);

            $order->items()->createMany(array_map(fn (array $item): array => [
                'product_id' => $item['product_id'],
                'type' => $item['type'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'is_new' => $item['is_new'] ?? false,
            ], $items));

            if ($hire !== null && $this->includesHire($items)) {
                $order->hireDetail()->create($hire);
            }

            if ($payment !== null) {
                $details = [
                    'payment_method' => $payment['payment_method'],
                    'transaction_date' => today()->toDateString(),
                    'reference' => $payment['reference'],
                ];

                if ((float) $payment['amount'] > 0) {
                    $this->addPayment($order, $capturedBy, ['amount' => $payment['amount'], ...$details]);
                }

                if ((float) $payment['deposit'] > 0 && $order->hireDetail) {
                    $this->addDeposit($order->hireDetail, $capturedBy, ['amount' => $payment['deposit'], ...$details]);
                }
            }

            return $order;
        });
    }

    /**
     * Captures a new order for a customer captured at the same time; the customer is only kept if the order is.
     *
     * @param  array{name: string, type: CustomerType|string, about: string|null, email: string|null, phone: string|null, phone_country_id: int|string|null}  $customerDetails
     * @param  list<array{product_id: int, type: OrderItemType, quantity: int, unit_price: string|int|float, is_new?: bool}>  $items
     * @param  array{id_type: IdType, hire_start_date: string, hire_end_date: string, security_deposit_amount: string|int|float}|null  $hire
     * @param  array{payment_method: PaymentMethod, amount: string|int|float, deposit: string|int|float, reference: string|null}|null  $payment
     */
    public function createWithNewCustomer(User $capturedBy, array $customerDetails, OrderStatus $status, array $items, ?array $hire = null, ?array $payment = null): Order
    {
        return DB::transaction(fn (): Order => $this->create(
            $capturedBy,
            $this->customerService->save(null, $customerDetails),
            $status,
            $items,
            $hire,
            $payment,
        ));
    }

    /**
     * Whether a payment is taken when the order is captured: any amount towards the total or any deposit received.
     */
    public function takesPayment(string|int|float|null $amountPaid, string|int|float|null $depositPaid): bool
    {
        return (float) $amountPaid > 0 || (float) $depositPaid > 0;
    }

    /**
     * The security deposit taken when the order is captured: only for hires, and only when it is received.
     */
    public function depositTakenNow(bool $includesHire, bool $depositReceived, mixed $securityDepositAmount): string
    {
        return $includesHire && $depositReceived && is_numeric($securityDepositAmount)
            ? $this->formatAmount(max((float) $securityDepositAmount, 0))
            : $this->formatAmount(0);
    }

    /**
     * What is still owed on a total after a payment; a blank or invalid payment counts as nothing paid.
     */
    public function balanceAfter(string $total, mixed $amountPaid): string
    {
        $paid = is_numeric($amountPaid) ? (float) $amountPaid : 0.0;

        return $this->formatAmount(max((float) $total - $paid, 0));
    }

    /**
     * Everything taken when the order is captured: the payment towards the total plus any deposit.
     */
    public function amountTakenNow(mixed $amountPaid, string $depositPaid): string
    {
        return $this->formatAmount((is_numeric($amountPaid) ? (float) $amountPaid : 0) + (float) $depositPaid);
    }

    /**
     * A line's total: its unit price times its quantity.
     */
    public function lineTotal(OrderItem $item): string
    {
        return $this->totalFor([['quantity' => $item->quantity, 'unit_price' => $item->unit_price]]);
    }

    /**
     * Cancelled orders take no further payments.
     */
    public function acceptsPayments(Order $order): bool
    {
        return $order->status !== OrderStatus::Cancelled;
    }

    /**
     * Whether a payment can be recorded now: the order accepts payments and something is still owed.
     */
    public function canTakePayment(Order $order): bool
    {
        return $this->acceptsPayments($order)
            && ((float) $this->balanceDue($order) > 0 || (float) $this->depositOutstanding($order) > 0);
    }

    /**
     * What a new payment is for by default: the balance, or the deposit once the balance is paid.
     *
     * @return 'balance'|'deposit'
     */
    public function defaultPaymentPurpose(Order $order): string
    {
        return (float) $this->balanceDue($order) <= 0 && (float) $this->depositOutstanding($order) > 0 ? 'deposit' : 'balance';
    }

    /**
     * What is outstanding for a payment purpose: 'balance' or 'deposit'.
     */
    public function outstandingFor(Order $order, string $purpose): string
    {
        return $purpose === 'deposit' ? $this->depositOutstanding($order) : $this->balanceDue($order);
    }

    /**
     * Every payment and deposit transaction on the order, oldest first.
     *
     * @return SupportCollection<int, Transaction>
     */
    public function paymentHistory(Order $order): SupportCollection
    {
        return $order->transactions
            ->toBase()
            ->concat($order->hireDetail->transactions ?? [])
            ->sortBy([['transaction_date', 'asc'], ['id', 'asc']])
            ->values();
    }

    /**
     * Records a payment towards the order total as a completed income transaction of the order.
     *
     * @param  array{payment_method: PaymentMethod|string, amount: string|int|float, transaction_date: string, reference: string|null}  $payment
     */
    public function addPayment(Order $order, User $recordedBy, array $payment): Transaction
    {
        return $this->recordIncome($order->transactions(), $recordedBy, $payment, __('Payment for order #:id', ['id' => $order->id]));
    }

    /**
     * Records a hire's security deposit as a completed income transaction of its hire details.
     *
     * @param  array{payment_method: PaymentMethod|string, amount: string|int|float, transaction_date: string, reference: string|null}  $deposit
     */
    public function addDeposit(HireDetail $hireDetail, User $recordedBy, array $deposit): Transaction
    {
        return $this->recordIncome($hireDetail->transactions(), $recordedBy, $deposit, __('Security deposit for order #:id', ['id' => $hireDetail->order_id]));
    }

    /**
     * What has been paid towards the order total so far: its completed income.
     */
    public function amountPaid(Order $order): string
    {
        return $this->formatAmount((float) $this->completedIncome($order->transactions())->sum('amount'));
    }

    /**
     * What is still owed on the order total.
     */
    public function balanceDue(Order $order): string
    {
        return $this->formatAmount(max((float) $order->total_amount - (float) $this->amountPaid($order), 0));
    }

    /**
     * The part of a hire's security deposit not yet received. Zero for orders without a hire.
     */
    public function depositOutstanding(Order $order): string
    {
        $hireDetail = $order->hireDetail;

        if (! $hireDetail) {
            return $this->formatAmount(0);
        }

        $received = (float) $this->completedIncome($hireDetail->transactions())->sum('amount');

        return $this->formatAmount(max((float) $hireDetail->security_deposit_amount - $received, 0));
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
     * Products whose whole stock is already on the order are left out.
     *
     * @param  array<int, int>  $quantitiesOnOrder  Quantity already on the order, keyed by product ID.
     * @return Collection<int, Product>
     */
    public function searchOrderableProducts(string $search, int $limit, array $quantitiesOnOrder = []): Collection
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
            ->tap(function ($query) use ($quantitiesOnOrder): void {
                foreach ($quantitiesOnOrder as $onOrderProductId => $quantityOnOrder) {
                    $query->whereNot(fn ($query) => $query
                        ->where('id', $onOrderProductId)
                        ->where('quantity', '<=', $quantityOnOrder));
                }
            })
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

        return $this->formatAmount($totalInCents / 100);
    }

    /**
     * @param  iterable<array{type: OrderItemType|string}>  $items
     */
    public function includesHire(iterable $items): bool
    {
        foreach ($items as $item) {
            $type = $item['type'] instanceof OrderItemType ? $item['type'] : OrderItemType::tryFrom((string) $item['type']);

            if ($type === OrderItemType::Hire) {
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

    /**
     * An amount as a plain two-decimal string, e.g. "1250.50", the form amounts are stored and compared in.
     */
    public function formatAmount(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }

    /**
     * @template TDeclaringModel of Order|HireDetail
     *
     * @param  MorphMany<Transaction, TDeclaringModel>  $transactions
     * @param  array{payment_method: PaymentMethod|string, amount: string|int|float, transaction_date: string, reference: string|null}  $details
     */
    private function recordIncome(MorphMany $transactions, User $recordedBy, array $details, string $description): Transaction
    {
        return $transactions->create([
            'type' => TransactionType::Income,
            'user_id' => $recordedBy->id,
            'payment_method' => $details['payment_method'],
            'status' => TransactionStatus::Completed,
            'amount' => $details['amount'],
            'notes' => $description.(filled($details['reference']) ? " · {$details['reference']}" : ''),
            'transaction_date' => $details['transaction_date'],
        ]);
    }

    /**
     * @template TDeclaringModel of Order|HireDetail
     *
     * @param  MorphMany<Transaction, TDeclaringModel>  $transactions
     * @return MorphMany<Transaction, TDeclaringModel>
     */
    private function completedIncome(MorphMany $transactions): MorphMany
    {
        return $transactions
            ->where('type', TransactionType::Income)
            ->where('status', TransactionStatus::Completed);
    }
}
