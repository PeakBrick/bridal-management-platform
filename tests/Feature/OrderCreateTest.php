<?php

use App\Enums\IdType;
use App\Enums\OrderItemType;
use App\Enums\OrderStatus;
use App\Enums\ProductStatus;
use App\Models\MediaAttachment;
use App\Models\Order;
use App\Models\Product;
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
            'type' => OrderItemType::Rental->value,
            'quantity' => 1,
            'unit_price' => '300.00',
            'is_new' => false,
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

test('a product without stock cannot be added', function () {
    $product = Product::factory()->create(['quantity' => 0]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $product->id)
        ->assertDispatched('toast', variant: 'danger')
        ->assertSet('items', []);
});

test('a sale order can be created', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->veil->id)
        ->set('items.0.type', OrderItemType::Sale->value)
        ->set('items.0.quantity', 3)
        ->set('items.0.unit_price', '19.99')
        ->set('status', OrderStatus::Completed->value)
        ->tap(fn ($component) => expect($component->instance()->total)->toBe('59.97'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.orders'));

    $order = Order::query()->with(['items', 'rentalDetail'])->sole();

    expect($order->user_id)->toBe($this->user->id)
        ->and($order->status)->toBe(OrderStatus::Completed)
        ->and($order->total_amount)->toBe('59.97')
        ->and($order->rentalDetail)->toBeNull()
        ->and($order->items)->toHaveCount(1)
        ->and($order->items->first()->type)->toBe(OrderItemType::Sale)
        ->and($order->items->first()->quantity)->toBe(3)
        ->and(session('toast.message'))->toBe("Order #{$order->id} created.");
});

test('a rental order saves its rental details', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->call('addProduct', $this->veil->id)
        ->set('items.1.type', OrderItemType::Sale->value)
        ->set('items.0.is_new', true)
        ->set('rentalStartDate', '2027-01-10')
        ->set('rentalEndDate', '2027-01-12')
        ->set('idType', IdType::Passport->value)
        ->set('securityDepositAmount', '200')
        ->call('save')
        ->assertHasNoErrors();

    $order = Order::query()->with(['items', 'rentalDetail'])->sole();

    expect($order->total_amount)->toBe('350.00')
        ->and($order->items->firstWhere('product_id', $this->gown->id)->is_new)->toBeTrue()
        ->and($order->rentalDetail->id_type)->toBe(IdType::Passport)
        ->and($order->rentalDetail->rental_start_date->toDateString())->toBe('2027-01-10')
        ->and($order->rentalDetail->rental_end_date->toDateString())->toBe('2027-01-12')
        ->and($order->rentalDetail->security_deposit_amount)->toBe('200.00');
});

test('rental details are required when the order includes a rental', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->set('rentalStartDate', '2027-01-10')
        ->set('rentalEndDate', '2027-01-09')
        ->set('securityDepositAmount', '')
        ->call('save')
        ->assertHasErrors(['rentalEndDate' => 'after_or_equal', 'securityDepositAmount' => 'required']);

    expect(Order::query()->count())->toBe(0);
});

test('an order needs at least one product', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('save')
        ->assertHasErrors(['items' => 'required']);
});

test('order lines are validated', function () {
    $this->actingAs($this->user);

    Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->gown->id)
        ->set('items.0.quantity', 3)
        ->set('items.0.unit_price', '')
        ->set('items.0.type', 'lease')
        ->set('status', OrderStatus::Cancelled->value)
        ->call('save')
        ->assertHasErrors(['items.0.quantity' => 'max', 'items.0.unit_price' => 'required', 'items.0.type', 'status'])
        ->assertSee('Only 2 in stock.');

    expect(Order::query()->count())->toBe(0);
});

test('a product retired after it was added cannot be ordered', function () {
    $this->actingAs($this->user);

    $component = Livewire::test('pages::admin.order-create')
        ->call('addProduct', $this->veil->id)
        ->set('items.0.type', OrderItemType::Sale->value);

    $this->veil->update(['status' => ProductStatus::Retired]);

    $component->call('save')->assertHasErrors(['items.0.product_id' => 'exists']);
});

test('order totals are worked out without rounding drift', function () {
    $total = app(OrderService::class)->totalFor([
        ['quantity' => 3, 'unit_price' => '19.99'],
        ['quantity' => 1, 'unit_price' => '0.10'],
        ['quantity' => 2, 'unit_price' => ''],
    ]);

    expect($total)->toBe('60.07');
});
