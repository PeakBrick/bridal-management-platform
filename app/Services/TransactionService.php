<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Records, edits and removes transactions, and totals them up.
 */
class TransactionService
{
    /**
     * Records a new transaction against `$recordedBy`, or updates `$transaction`.
     *
     * @param  array{type: TransactionType|string, amount: string|int|float, payment_method: PaymentMethod|string, status: TransactionStatus|string, transaction_date: string, notes: string|null}  $details
     */
    public function save(?Transaction $transaction, array $details, User $recordedBy): Transaction
    {
        $attributes = [
            'type' => $details['type'],
            'amount' => $details['amount'],
            'payment_method' => $details['payment_method'],
            'status' => $details['status'],
            'transaction_date' => $details['transaction_date'],
            'notes' => filled($details['notes']) ? $details['notes'] : null,
        ];

        if ($transaction) {
            $transaction->update($attributes);

            return $transaction;
        }

        return Transaction::query()->create($attributes + ['user_id' => $recordedBy->id]);
    }

    public function delete(Transaction $transaction): void
    {
        $transaction->delete();
    }

    /**
     * Completed income, expenses and the net between them, plus how many are still pending, for the given transactions.
     *
     * @param  Builder<Transaction>  $transactions
     * @return array{income: float, expenses: float, net: float, pending: int}
     */
    public function summarise(Builder $transactions): array
    {
        $totals = (clone $transactions)
            ->where('status', TransactionStatus::Completed)
            ->selectRaw('type, sum(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (float) ($totals[TransactionType::Income->value] ?? 0);
        $expenses = (float) ($totals[TransactionType::Expense->value] ?? 0);

        return [
            'income' => $income,
            'expenses' => $expenses,
            'net' => $income - $expenses,
            'pending' => (clone $transactions)->where('status', TransactionStatus::Pending)->count(),
        ];
    }
}
