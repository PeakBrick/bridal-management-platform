<?php

use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ProductStatus;
use App\Enums\TransactionType;
use App\Models\Country;
use App\Models\Customer;
use App\Models\MediaAttachment;
use App\Models\Order;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create();
    $this->gown = Product::factory()->create(['name' => 'Ivory lace gown', 'suggested_rent_amount' => 300, 'quantity' => 2]);
    $this->veil = Product::factory()->create(['name' => 'Cathedral veil', 'suggested_rent_amount' => 50, 'quantity' => 5]);
});

test('guests cannot create orders', function () {
    $this->get(route('admin.orders.create'))->assertRedirect(route('login'));
});

test('the orders page links to the new order page', function () {
    $this->actingAs($this->user)
        ->get(route('admin.orders'))
        ->assertOk()
        ->assertSee(route('admin.orders.create'));

    $this->get(route('admin.orders.create'))->assertOk()->assertSee('New order');
});

test('products can be found by name, with their cover image', function () {
    $cover = MediaAttachment::factory()->for($this->gown, 'attachable')->create();
    Product::factory()->create(['name' => 'Retired lace gown', 'status' => ProductStatus::Retired]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->set('productSearch', 'lace')
        ->assertSee('Ivory lace gown')
        ->assertSeeHtml('src="'.$cover->media->url.'"')
        ->assertDontSee('Retired lace gown')
        ->assertDontSee('Cathedral veil');
});

test('products can be found by ID, with an exact match listed first', function (string $search) {
    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.order-create')->set('productSearch', sprintf($search, $this->veil->id));

    expect($component->instance()->productResults->first()->is($this->veil))->toBeTrue();
})->with([
    'plain ID' => '%d',
    'hash ID' => '#%d',
]);

test('a product can be added from the search results', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->set('productSearch', 'gown')
        ->call('addProduct', $this->gown->id)
        ->assertSet('productSearch', '')
        ->assertSet('items', [[
            'product_id' => $this->gown->id,
            'type' => OrderItemType::Hire->value,
            'quantity' => 1,
            'unit_price' => '300.00',
        ]])
        ->call('addProduct', $this->gown->id)
        ->assertSet('items.0.quantity', 2)
        ->assertCount('items', 1)
        ->call('addProduct', $this->veil->id)
        ->assertCount('items', 2)
        ->call('removeItem', 0)
        ->assertSet('items.0.product_id', $this->veil->id)
        ->assertCount('items', 1);
});

test('a product whose whole stock is on the order is no longer found or added', function () {
    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->set('productSearch', 'gown');

    expect($component->instance()->productResults->modelKeys())->toBe([$this->gown->id]);

    $component->call('addProduct', $this->gown->id)->set('productSearch', 'gown');

    expect($component->instance()->productResults)->toBeEmpty();

    $component->call('addProduct', $this->gown->id)
        ->assertDispatched('toast', variant: 'danger')
        ->assertSet('items.0.quantity', 2)
        ->set('items.0.quantity', 1)
        ->set('productSearch', 'gown');

    expect($component->instance()->productResults->modelKeys())->toBe([$this->gown->id]);
});

test('a product without stock cannot be added', function () {
    $product = Product::factory()->create(['quantity' => 0]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $product->id)
        ->assertDispatched('toast', variant: 'danger')
        ->assertSet('items', []);
});

test('items are checked before moving on to the customer step', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('continueToCustomer')
        ->assertHasErrors(['items' => 'required'])
        ->assertSet('step', 1)
        ->call('addProduct', $this->gown->id)
        ->call('continueToCustomer')
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->call('backToItems')
        ->assertSet('step', 1);
});

test('order lines are validated', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->set('items.0.quantity', 3)
        ->set('items.0.unit_price', '')
        ->set('items.0.type', 'lease')
        ->call('continueToCustomer')
        ->assertHasErrors(['items.0.quantity' => 'max', 'items.0.unit_price' => 'required', 'items.0.type'])
        ->assertSet('step', 1)
        ->assertSee('Only 2 in stock.');
});

test('a sale order can be created for an existing customer', function () {
    $customer = Customer::factory()->create(['name' => 'Amara Okafor']);
    Customer::factory()->create(['name' => 'Grace Achieng']);

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->veil->id)
        ->set('items.0.type', OrderItemType::Sale->value)
        ->set('items.0.quantity', 3)
        ->set('items.0.unit_price', '19.99')
        ->set('status', OrderStatus::Completed->value)
        ->tap(fn ($component) => expect($component->instance()->total)->toBe('59.97'))
        ->call('continueToCustomer')
        ->assertDontSee('Security deposit')
        ->set('customerSearch', 'amara');

    expect($component->instance()->customerResults->modelKeys())->toBe([$customer->id]);

    $component->call('selectCustomer', $customer->id)
        ->assertSee('Amara Okafor')
        ->call('continueToPayment')
        ->assertSet('step', 3)
        ->assertSet('amountPaid', '59.97')
        ->call('save')
        ->assertHasNoErrors();

    $order = Order::query()->with(['items', 'hireDetail'])->sole();

    $component->assertRedirect(route('admin.orders.show', $order));

    expect($order->user_id)->toBe($this->user->id)
        ->and($order->customer_id)->toBe($customer->id)
        ->and($order->status)->toBe(OrderStatus::Completed)
        ->and($order->total_amount)->toBe('59.97')
        ->and($order->hireDetail)->toBeNull()
        ->and($order->items)->toHaveCount(1)
        ->and($order->items->first()->type)->toBe(OrderItemType::Sale)
        ->and($order->items->first()->quantity)->toBe(3)
        ->and($order->items->first()->unit_price)->toBe('19.99')
        ->and($order->transactions()->sole()->only(['type', 'payment_method', 'amount', 'user_id']))->toBe([
            'type' => TransactionType::Income,
            'payment_method' => PaymentMethod::Cash,
            'amount' => '59.97',
            'user_id' => $this->user->id,
        ])
        ->and(session('toast.message'))->toBe("Order #{$order->id} created.");
});

test('a hire order captures a new customer, the hire details and a part payment with the deposit', function () {
    $country = Country::factory()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->call('addProduct', $this->veil->id)
        ->set('items.1.type', OrderItemType::Sale->value)
        ->call('continueToCustomer')
        ->assertSee('Security deposit')
        ->set('customerMode', 'new')
        ->set('customerName', 'Sophie Laurent')
        ->set('customerEmail', 'sophie@example.com')
        ->set('customerPhoneCountryId', (string) $country->id)
        ->set('customerPhone', '700123456')
        ->set('hireStartDate', '2027-01-10')
        ->set('hireEndDate', '2027-01-12')
        ->set('idType', IdType::Passport->value)
        ->set('securityDepositAmount', '200')
        ->call('continueToPayment')
        ->assertSee('Security deposit received now')
        ->set('amountPaid', '100')
        ->set('paymentMethod', PaymentMethod::MobileMoney->value)
        ->set('paymentReference', 'MM-4821')
        ->assertSee('Balance due')
        ->call('save')
        ->assertHasNoErrors();

    $order = Order::query()->with(['items', 'hireDetail.transactions', 'customer.emails', 'customer.phones', 'transactions'])->sole();

    expect($order->total_amount)->toBe('350.00')
        ->and($order->items->every(fn ($item) => $item->is_new === false))->toBeTrue()
        ->and($order->customer->name)->toBe('Sophie Laurent')
        ->and($order->customer->emails->sole()->email_address)->toBe('sophie@example.com')
        ->and($order->customer->phones->sole()->country_id)->toBe($country->id)
        ->and($order->hireDetail->id_type)->toBe(IdType::Passport)
        ->and($order->hireDetail->hire_start_date->toDateString())->toBe('2027-01-10')
        ->and($order->hireDetail->hire_end_date->toDateString())->toBe('2027-01-12')
        ->and($order->hireDetail->security_deposit_amount)->toBe('200.00')
        ->and($order->transactions->sole()->only(['notes', 'amount', 'payment_method']))->toBe([
            'notes' => "Payment for order #{$order->id} · MM-4821",
            'amount' => '100.00',
            'payment_method' => PaymentMethod::MobileMoney,
        ])
        ->and($order->hireDetail->transactions->sole()->only(['notes', 'amount', 'payment_method']))->toBe([
            'notes' => "Security deposit for order #{$order->id} · MM-4821",
            'amount' => '200.00',
            'payment_method' => PaymentMethod::MobileMoney,
        ]);
});

test('an order can be created with nothing paid yet', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->call('continueToCustomer')
        ->call('selectCustomer', $customer->id)
        ->set('hireEndDate', today()->addDays(3)->toDateString())
        ->set('securityDepositAmount', '150')
        ->call('continueToPayment')
        ->set('amountPaid', '0')
        ->set('depositReceived', false)
        ->set('paymentMethod', '')
        ->call('save')
        ->assertHasNoErrors();

    expect(Order::query()->sole()->total_amount)->toBe('300.00')
        ->and(Transaction::query()->count())->toBe(0);
});

test('the payment is validated', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->veil->id)
        ->set('items.0.type', OrderItemType::Sale->value)
        ->call('continueToCustomer')
        ->call('selectCustomer', $customer->id)
        ->call('continueToPayment')
        ->set('amountPaid', '50.01')
        ->set('paymentMethod', '')
        ->call('save')
        ->assertHasErrors(['amountPaid' => 'max', 'paymentMethod' => 'required'])
        ->assertSet('step', 3);

    expect(Order::query()->count())->toBe(0);
});

test('the customer step is validated', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->call('continueToCustomer')
        ->set('status', OrderStatus::Cancelled->value)
        ->set('hireStartDate', '2027-01-10')
        ->set('hireEndDate', '2027-01-09')
        ->set('securityDepositAmount', '')
        ->call('continueToPayment')
        ->assertHasErrors(['customerId' => 'required', 'status', 'hireEndDate' => 'after_or_equal', 'securityDepositAmount' => 'required'])
        ->assertSet('step', 2)
        ->set('customerMode', 'new')
        ->set('customerPhone', '700123456')
        ->set('customerPhoneCountryId', '')
        ->call('continueToPayment')
        ->assertHasErrors(['customerName' => 'required', 'customerPhoneCountryId' => 'required_with']);

    expect(Order::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0);
});

test('a customer who cannot be found can be added as a new one', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->call('continueToCustomer')
        ->set('customerSearch', 'Nadia Mensah')
        ->assertSee('No customers match')
        ->call('addSearchedCustomer')
        ->assertSet('customerMode', 'new')
        ->assertSet('customerName', 'Nadia Mensah');
});

test('a product retired after it was added sends the order back to the items step', function () {
    $customer = Customer::factory()->create();

    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->veil->id)
        ->set('items.0.type', OrderItemType::Sale->value)
        ->call('continueToCustomer')
        ->call('selectCustomer', $customer->id);

    $this->veil->update(['status' => ProductStatus::Retired]);

    $component->call('save')
        ->assertHasErrors(['items.0.product_id' => 'exists'])
        ->assertSet('step', 1);

    expect(Order::query()->count())->toBe(0);
});

test('order totals are worked out without rounding drift', function () {
    $total = app(OrderService::class)->totalFor([
        ['quantity' => 3, 'unit_price' => '19.99'],
        ['quantity' => 1, 'unit_price' => '0.10'],
        ['quantity' => 2, 'unit_price' => ''],
    ]);

    expect($total)->toBe('60.07');
});
