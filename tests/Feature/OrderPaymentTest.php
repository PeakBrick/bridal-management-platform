<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\TransactionType;
use App\Models\HireDetail;
use App\Models\Order;
use App\Models\Transaction;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->order = Order::factory()->create(['total_amount' => '500.00']);

    $this->actingAs($this->user);
});

test('a payment can be added to an order that has already been created', function () {
    Transaction::factory()->income()->for($this->order, 'transactionable')->create(['amount' => '200.00']);

    Livewire::test('pages::admin.order', ['order' => $this->order])
        ->call('startPayment')
        ->assertSet('recordingPayment', true)
        ->assertSet('paymentFor', 'balance')
        ->assertSet('paymentAmount', '300.00')
        ->set('paymentAmount', '120')
        ->set('paymentMethod', PaymentMethod::BankDeposit->value)
        ->set('paymentDate', today()->subDay()->toDateString())
        ->set('paymentReference', 'TT-889')
        ->call('recordPayment')
        ->assertHasNoErrors()
        ->assertSet('recordingPayment', false)
        ->assertDispatched('toast', variant: 'success')
        ->assertSee('Payment for order #'.$this->order->id.' · TT-889');

    $payment = $this->order->transactions()->latest('id')->first();

    expect($payment->amount)->toBe('120.00')
        ->and($payment->type)->toBe(TransactionType::Income)
        ->and($payment->payment_method)->toBe(PaymentMethod::BankDeposit)
        ->and($payment->user_id)->toBe($this->user->id)
        ->and($payment->transaction_date->toDateString())->toBe(today()->subDay()->toDateString());
});

test('an outstanding security deposit can be taken after the order is created', function () {
    $hireDetail = HireDetail::factory()->for($this->order)->create(['security_deposit_amount' => '150.00']);
    Transaction::factory()->income()->for($this->order, 'transactionable')->create(['amount' => '500.00']);

    Livewire::test('pages::admin.order', ['order' => $this->order])
        ->call('startPayment')
        ->assertSet('paymentFor', 'deposit')
        ->assertSet('paymentAmount', '150.00')
        ->call('recordPayment')
        ->assertHasNoErrors();

    expect($hireDetail->transactions()->sole()->amount)->toBe('150.00')
        ->and($this->order->transactions()->count())->toBe(1);
});

test('a payment cannot be more than what is outstanding', function () {
    HireDetail::factory()->for($this->order)->create(['security_deposit_amount' => '150.00']);
    Transaction::factory()->income()->for($this->order, 'transactionable')->create(['amount' => '450.00']);

    Livewire::test('pages::admin.order', ['order' => $this->order])
        ->call('startPayment')
        ->set('paymentAmount', '50.01')
        ->call('recordPayment')
        ->assertHasErrors(['paymentAmount' => 'max'])
        ->set('paymentFor', 'deposit')
        ->assertSet('paymentAmount', '150.00')
        ->set('paymentAmount', '0')
        ->set('paymentDate', today()->addDay()->toDateString())
        ->call('recordPayment')
        ->assertHasErrors(['paymentAmount' => 'gt', 'paymentDate' => 'before_or_equal']);

    expect($this->order->transactions()->count())->toBe(1);
});

test('pending payments and expenses do not count towards what has been paid', function () {
    Transaction::factory()->income()->pending()->for($this->order, 'transactionable')->create(['amount' => '100.00']);
    Transaction::factory()->expense()->for($this->order, 'transactionable')->create(['amount' => '100.00']);

    Livewire::test('pages::admin.order', ['order' => $this->order])
        ->call('startPayment')
        ->assertSet('paymentAmount', '500.00');
});

test('payments cannot be taken on a cancelled order', function () {
    $this->order->update(['status' => OrderStatus::Cancelled]);

    Livewire::test('pages::admin.order', ['order' => $this->order])
        ->call('startPayment')
        ->call('recordPayment')
        ->assertHasErrors(['paymentAmount']);

    expect($this->order->transactions()->count())->toBe(0);
});

test('the orders list record payment link opens the payment form', function () {
    Livewire::withQueryParams(['payment' => 1])
        ->test('pages::admin.order', ['order' => $this->order])
        ->assertSet('recordingPayment', true)
        ->assertSet('paymentAmount', '500.00');
});

test('the payment form does not open from the link once nothing is outstanding', function () {
    Transaction::factory()->income()->for($this->order, 'transactionable')->create(['amount' => '500.00']);

    Livewire::withQueryParams(['payment' => 1])
        ->test('pages::admin.order', ['order' => $this->order])
        ->assertSet('recordingPayment', false);
});
