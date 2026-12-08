<?php

use App\Enums\PaymentMethod;
use App\Enums\TransactionStatus;
use App\Enums\TransactionType;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;

test('a new transaction is recorded against the staff member', function () {
    $user = User::factory()->create();

    $transaction = app(TransactionService::class)->save(null, [
        'type' => TransactionType::Income->value,
        'amount' => '150',
        'payment_method' => PaymentMethod::Cash->value,
        'status' => TransactionStatus::Completed->value,
        'transaction_date' => '2026-12-01',
        'notes' => '',
    ], $user);

    expect($transaction->user_id)->toBe($user->id)
        ->and($transaction->notes)->toBeNull()
        ->and($transaction->amount)->toBe('150.00');
});

test('editing a transaction keeps who recorded it', function () {
    $transaction = Transaction::factory()->income()->create(['amount' => 100]);
    $recordedBy = $transaction->user_id;

    app(TransactionService::class)->save($transaction, [
        'type' => TransactionType::Expense->value,
        'amount' => '80',
        'payment_method' => PaymentMethod::Cash->value,
        'status' => TransactionStatus::Completed->value,
        'transaction_date' => '2026-12-01',
        'notes' => 'Dry cleaning',
    ], User::factory()->create());

    expect($transaction->fresh())
        ->user_id->toBe($recordedBy)
        ->type->toBe(TransactionType::Expense)
        ->notes->toBe('Dry cleaning');
});

test('the summary totals completed income and expenses and counts pending ones', function () {
    Transaction::factory()->income()->create(['amount' => 500]);
    Transaction::factory()->income()->create(['amount' => 250]);
    Transaction::factory()->expense()->create(['amount' => 100]);
    Transaction::factory()->income()->pending()->create(['amount' => 999]);

    expect(app(TransactionService::class)->summarise(Transaction::query()))->toBe([
        'income' => 750.0,
        'expenses' => 100.0,
        'net' => 650.0,
        'pending' => 1,
    ]);
});
