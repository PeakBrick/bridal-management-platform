<?php

use App\Enums\OrderStatus;
use App\Enums\TaskStatus;
use App\Enums\TransactionType;
use App\Models\Country;
use App\Models\Customer;
use App\Models\HireDetail;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Phone;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;
use Database\Factories\MeasurementTemplateFactory;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
});

describe('authentication', function () {
    test('guests are redirected to the login page', function () {
        auth()->logout();

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    });

    test('users can sign in with valid credentials', function () {
        Livewire::test('pages::auth.login')
            ->set('email', $this->user->email)
            ->set('password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->user);
    });

    test('users cannot sign in with an invalid password', function () {
        Livewire::test('pages::auth.login')
            ->set('email', $this->user->email)
            ->set('password', 'wrong-password')
            ->call('login')
            ->assertHasErrors('email');

        $this->assertGuest();
    });

    test('users can sign out', function () {
        $this->actingAs($this->user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    });
});

test('every admin page renders for a signed in user', function (string $routeName) {
    $this->actingAs($this->user)->get(route($routeName))->assertOk();
})->with([
    'admin.dashboard',
    'admin.orders',
    'admin.products',
    'admin.product-categories',
    'admin.measurement-templates',
    'admin.measurement-fields',
    'admin.gallery',
    'admin.customers',
    'admin.tasks',
    'admin.transactions',
    'admin.vendors',
    'admin.ui-kit',
]);

test('a measurement template page renders its fields', function () {
    $templateField = MeasurementTemplateField::factory()->create(['label' => 'Full bust']);

    $this->actingAs($this->user)
        ->get(route('admin.measurement-templates.show', $templateField->template))
        ->assertOk()
        ->assertSee('Full bust');
});

test('the dashboard summarises orders, rentals and income', function () {
    $order = Order::factory()->for($this->user)->create();
    OrderItem::factory()->for($order)->create();
    HireDetail::factory()->for($order)->create(['hire_start_date' => today()->subDay(), 'hire_end_date' => today()->subDay()]);
    Product::factory()->rentedOut()->create();
    Transaction::factory()->income()->create(['transaction_date' => today(), 'amount' => 1200]);
    Transaction::factory()->expense()->create(['transaction_date' => today(), 'amount' => 200]);

    $this->actingAs($this->user);

    Livewire::test('pages::admin.dashboard')
        ->assertSee('#'.$order->id)
        ->assertSee('1 overdue')
        ->tap(function ($component) {
            expect($component->instance()->stats['revenue'])->toBe(1200.0)
                ->and($component->instance()->cashFlow['totalExpenses'])->toBe(200.0)
                ->and($component->instance()->utilisation)->toBe(50.0);
        })
        ->set('range', '30')
        ->tap(fn ($component) => expect($component->instance()->cashFlow['labels'])->toHaveCount(30));
});

describe('orders', function () {
    test('orders can be filtered by status', function () {
        $pending = Order::factory()->create();
        $completed = Order::factory()->completed()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.orders')
            ->set('status', OrderStatus::Completed->value)
            ->assertSee('#'.$completed->id)
            ->assertDontSee('#'.$pending->id.'<', false);
    });

    test('an order status can be changed', function () {
        $order = Order::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.orders')
            ->call('updateStatus', $order->id, OrderStatus::Confirmed->value)
            ->assertDispatched('toast');

        expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
    });

    test('the order details page shows the order', function () {
        $item = OrderItem::factory()->create();
        $item->order->customer()->associate(Customer::factory()->create(['name' => 'Amara Okafor']))->save();

        $this->actingAs($this->user)
            ->get(route('admin.orders.show', $item->order))
            ->assertOk()
            ->assertSee('Order #'.$item->order_id)
            ->assertSee($item->product->name)
            ->assertSee('Amara Okafor');
    });

    test('an order status can be changed from its details page', function () {
        $order = Order::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.order', ['order' => $order])
            ->call('updateStatus', OrderStatus::Confirmed->value)
            ->assertDispatched('toast', variant: 'success')
            ->call('updateStatus', 'shipped')
            ->assertHasErrors('status');

        expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
    });

    test('deleting an order from its details page returns to the orders list', function () {
        $order = Order::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.order', ['order' => $order])
            ->call('delete')
            ->assertRedirect(route('admin.orders'));

        $this->assertModelMissing($order);
    });

    test('an invalid order status is rejected', function () {
        $order = Order::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.orders')
            ->call('updateStatus', $order->id, 'shipped')
            ->assertHasErrors('status');

        expect($order->fresh()->status)->toBe(OrderStatus::Pending);
    });
});

describe('products', function () {
    test('a product can be created', function () {
        $category = ProductCategory::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.products')
            ->call('create')
            ->set('name', 'Ivory lace gown')
            ->set('productCategoryId', (string) $category->id)
            ->set('cleaningAmount', '25')
            ->set('suggestedRentAmount', '300')
            ->set('quantity', '3')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal');

        $this->assertDatabaseHas('products', [
            'name' => 'Ivory lace gown',
            'product_category_id' => $category->id,
            'suggested_rent_amount' => 300,
            'quantity' => 3,
        ]);
    });

    test('product details are validated', function () {
        $this->actingAs($this->user);

        Livewire::test('pages::admin.products')
            ->call('create')
            ->set('cleaningAmount', '-5')
            ->set('status', 'missing')
            ->set('quantity', '-1')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'productCategoryId' => 'required', 'cleaningAmount' => 'min', 'status', 'quantity' => 'min']);
    });

    test('a product can be updated', function () {
        $product = Product::factory()->create(['name' => 'Old name', 'quantity' => 2]);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.products')
            ->call('edit', $product->id)
            ->assertSet('name', 'Old name')
            ->assertSet('quantity', '2')
            ->set('name', 'New name')
            ->set('quantity', '4')
            ->call('save')
            ->assertHasNoErrors();

        expect($product->fresh()->name)->toBe('New name')
            ->and($product->fresh()->quantity)->toBe(4)
            ->and(Product::query()->count())->toBe(1);
    });

    test('a product on an order cannot be deleted', function () {
        $item = OrderItem::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.products')
            ->call('delete', $item->product_id)
            ->assertDispatched('toast', variant: 'danger');

        $this->assertModelExists($item->product);
    });
});

describe('product categories', function () {
    test('a product category can be created', function () {
        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->call('create')
            ->set('name', '  Wedding gowns ')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal')
            ->assertSee('Wedding gowns');

        expect(ProductCategory::query()->sole()->name)->toBe('Wedding gowns');
    });

    test('product category names must be present and unique', function () {
        ProductCategory::factory()->create(['name' => 'Veils']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->call('save')
            ->assertHasErrors(['name' => 'required'])
            ->set('name', 'Veils')
            ->call('save')
            ->assertHasErrors(['name' => 'unique']);

        expect(ProductCategory::query()->count())->toBe(1);
    });

    test('a product category can be renamed without tripping the unique rule', function () {
        $category = ProductCategory::factory()->create(['name' => 'Suits']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->call('edit', $category->id)
            ->assertSet('name', 'Suits')
            ->call('save')
            ->assertHasNoErrors()
            ->call('edit', $category->id)
            ->set('name', 'Groom suits')
            ->call('save')
            ->assertHasNoErrors();

        expect($category->fresh()->name)->toBe('Groom suits')
            ->and(ProductCategory::query()->count())->toBe(1);
    });

    test('a product category can be linked to a measurement template and unlinked again', function () {
        $template = MeasurementTemplate::factory()->create();

        $this->actingAs($this->user);

        $component = Livewire::test('pages::admin.product-categories')
            ->call('create')
            ->set('name', 'Wedding gowns')
            ->set('measurementTemplateId', $template->id)
            ->call('save')
            ->assertHasNoErrors();

        $category = ProductCategory::query()->sole();
        expect($category->measurement_template_id)->toBe($template->id);

        $component->call('edit', $category->id)
            ->assertSet('measurementTemplateId', $template->id)
            ->set('measurementTemplateId', null)
            ->call('save')
            ->assertHasNoErrors();

        expect($category->fresh()->measurement_template_id)->toBeNull();
    });

    test('an inactive or deleted measurement template cannot be newly linked to a category', function (MeasurementTemplateFactory $templateFactory) {
        $template = $templateFactory->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->set('name', 'Veils')
            ->set('measurementTemplateId', $template->id)
            ->call('save')
            ->assertHasErrors(['measurementTemplateId' => 'exists']);
    })->with([
        'inactive template' => fn () => MeasurementTemplate::factory()->inactive(),
        'deleted template' => fn () => MeasurementTemplate::factory()->trashed(),
    ]);

    test('a category keeps its measurement template after the template is deactivated', function () {
        $category = ProductCategory::factory()->withMeasurementTemplate()->create(['name' => 'Suits']);
        $category->measurementTemplate->update(['is_active' => false]);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->call('edit', $category->id)
            ->set('name', 'Groom suits')
            ->call('save')
            ->assertHasNoErrors();

        expect($category->fresh()->measurement_template_id)->not->toBeNull();
    });

    test('a product category with products cannot be deleted', function () {
        $product = Product::factory()->create();
        $emptyCategory = ProductCategory::factory()->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.product-categories')
            ->call('delete', $product->product_category_id)
            ->assertDispatched('toast', variant: 'danger')
            ->call('delete', $emptyCategory->id)
            ->assertDispatched('toast', variant: 'success');

        $this->assertModelExists($product->category);
        $this->assertModelMissing($emptyCategory);
    });
});

describe('customers', function () {
    test('a customer is created with a primary email and phone', function () {
        $this->actingAs($this->user);

        $uganda = Country::query()->where('name', 'Uganda')->sole();

        Livewire::test('pages::admin.customers')
            ->call('create')
            ->assertSet('phoneCountryId', (string) $uganda->id)
            ->set('name', 'Amara Okafor')
            ->set('email', 'amara@example.com')
            ->set('phone', '700 000000')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('+256 700 000000');

        $customer = Customer::query()->where('name', 'Amara Okafor')->sole();

        expect($customer->emails()->sole())->email_address->toBe('amara@example.com')->is_primary->toBeTrue()
            ->and($customer->phones()->sole())->phone->toBe('700 000000')->country_id->toBe($uganda->id);
    });

    test('a customer phone country can be changed', function () {
        $kenya = Country::query()->where('name', 'Kenya')->sole();
        $customer = Customer::factory()->create();
        $phone = Phone::factory()->for($customer, 'phoneable')->primary()->create(['phone' => '712 345678']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.customers')
            ->call('edit', $customer->id)
            ->assertSet('phoneCountryId', (string) $phone->country_id)
            ->set('phoneCountryId', (string) $kenya->id)
            ->call('save')
            ->assertHasNoErrors();

        expect($phone->fresh()->country_id)->toBe($kenya->id);
    });

    test('a phone number needs a valid country code', function () {
        $this->actingAs($this->user);

        Livewire::test('pages::admin.customers')
            ->call('create')
            ->set('name', 'No Code')
            ->set('phone', '700 000000')
            ->set('phoneCountryId', '')
            ->call('save')
            ->assertHasErrors(['phoneCountryId' => 'required_with'])
            ->set('phoneCountryId', '999999')
            ->call('save')
            ->assertHasErrors(['phoneCountryId' => 'exists']);

        expect(Customer::query()->count())->toBe(0);
    });

    test('clearing a customer email removes it', function () {
        $customer = Customer::factory()->create();
        $customer->emails()->create(['email_address' => 'old@example.com', 'is_primary' => true]);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.customers')
            ->call('edit', $customer->id)
            ->assertSet('email', 'old@example.com')
            ->set('email', '')
            ->call('save')
            ->assertHasNoErrors();

        expect($customer->emails()->count())->toBe(0);
    });

    test('customers can be searched by email', function () {
        $match = Customer::factory()->create(['name' => 'Findable Person']);
        $match->emails()->create(['email_address' => 'findme@example.com', 'is_primary' => true]);
        Customer::factory()->create(['name' => 'Hidden Person']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.customers')
            ->set('search', 'findme')
            ->assertSee('Findable Person')
            ->assertDontSee('Hidden Person');
    });
});

describe('tasks', function () {
    test('a task can be created by the signed in user', function () {
        $this->actingAs($this->user);

        Livewire::test('pages::admin.tasks')
            ->call('create', TaskStatus::InProgress->value)
            ->assertSet('assignedTo', (string) $this->user->id)
            ->set('title', 'Steam the veil')
            ->call('save')
            ->assertHasNoErrors();

        expect(Task::query()->sole())
            ->title->toBe('Steam the veil')
            ->status->toBe(TaskStatus::InProgress)
            ->created_by->toBe($this->user->id);
    });

    test('dragging a task to another column updates its status and order', function () {
        $first = Task::factory()->create(['status' => TaskStatus::Done, 'position' => 0]);
        $second = Task::factory()->create(['status' => TaskStatus::Done, 'position' => 1]);
        $moving = Task::factory()->create(['status' => TaskStatus::Todo]);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.tasks')->call('moveTask', $moving->id, 1, TaskStatus::Done->value);

        expect($moving->fresh())->status->toBe(TaskStatus::Done)->position->toBe(1)->completed_at->not->toBeNull()
            ->and($first->fresh()->position)->toBe(0)
            ->and($second->fresh()->position)->toBe(2);
    });

    test('archived tasks leave the board', function () {
        $task = Task::factory()->create(['title' => 'Archive me']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.tasks')
            ->assertSee('Archive me')
            ->call('archive', $task->id)
            ->assertDontSee('Archive me');

        expect($task->fresh()->is_archived)->toBeTrue();
    });
});

describe('transactions', function () {
    test('a transaction is recorded against the signed in user', function () {
        $this->actingAs($this->user);

        Livewire::test('pages::admin.transactions')
            ->call('create', TransactionType::Expense->value)
            ->assertSet('transactionDate', today()->toDateString())
            ->set('amount', '75.50')
            ->set('notes', 'Dry cleaning')
            ->call('save')
            ->assertHasNoErrors();

        expect(Transaction::query()->sole())
            ->type->toBe(TransactionType::Expense)
            ->user_id->toBe($this->user->id)
            ->amount->toBe('75.50');
    });

    test('the summary reflects the type filter', function () {
        Transaction::factory()->income()->create(['amount' => 500]);
        Transaction::factory()->expense()->create(['amount' => 120]);
        Transaction::factory()->income()->pending()->create(['amount' => 999]);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.transactions')
            ->tap(fn ($component) => expect($component->instance()->summary)->toMatchArray(['income' => 500.0, 'expenses' => 120.0, 'net' => 380.0, 'pending' => 1]))
            ->set('type', TransactionType::Expense->value)
            ->tap(fn ($component) => expect($component->instance()->summary)->toMatchArray(['income' => 0.0, 'expenses' => 120.0, 'pending' => 0]));
    });
});

describe('vendors', function () {
    test('a vendor is created with categories', function () {
        $categories = VendorCategory::factory()->count(2)->create();

        $this->actingAs($this->user);

        Livewire::test('pages::admin.vendors')
            ->call('create')
            ->set('name', 'Sparkle Cleaners')
            ->set('categoryIds', $categories->pluck('id')->map(fn (int $id): string => (string) $id)->all())
            ->call('save')
            ->assertHasNoErrors();

        expect(Vendor::query()->sole()->categories)->toHaveCount(2);
    });

    test('a vendor can be deactivated and filtered out', function () {
        $vendor = Vendor::factory()->create(['name' => 'Toggle Tailors']);

        $this->actingAs($this->user);

        Livewire::test('pages::admin.vendors')
            ->call('toggleActive', $vendor->id)
            ->set('activeOnly', true)
            ->assertDontSee('Toggle Tailors');

        expect($vendor->fresh()->is_active)->toBeFalse();
    });
});
