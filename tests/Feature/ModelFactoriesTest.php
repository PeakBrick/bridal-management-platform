<?php

use App\Enums\OrderStatus;
use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Enums\TransactionStatus;
use App\Enums\UserType;
use App\Models\Address;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Email;
use App\Models\HistoryLog;
use App\Models\MeasurementField;
use App\Models\MeasurementSet;
use App\Models\MeasurementTemplate;
use App\Models\MeasurementTemplateField;
use App\Models\MeasurementValue;
use App\Models\Media;
use App\Models\MediaAttachment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Phone;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\RentalDetail;
use App\Models\Task;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorCategory;

test('every model factory persists a record', function (string $modelClass) {
    $model = $modelClass::factory()->create();

    expect($model->exists)->toBeTrue();
    $this->assertModelExists($model);
})->with([
    Address::class,
    Country::class,
    Customer::class,
    Email::class,
    HistoryLog::class,
    MeasurementField::class,
    MeasurementSet::class,
    MeasurementTemplate::class,
    MeasurementTemplateField::class,
    MeasurementValue::class,
    Media::class,
    MediaAttachment::class,
    Order::class,
    OrderItem::class,
    Phone::class,
    Product::class,
    ProductCategory::class,
    RentalDetail::class,
    Task::class,
    Transaction::class,
    User::class,
    Vendor::class,
    VendorCategory::class,
]);

test('bot users are stored without a password', function () {
    $bot = User::factory()->bot()->create();

    expect($bot->type)->toBe(UserType::Bot)
        ->and($bot->isBot())->toBeTrue()
        ->and($bot->fresh()->password)->toBeNull();
});

test('unsaved models expose the database defaults', function () {
    expect((new Order)->status)->toBe(OrderStatus::Pending)
        ->and((new Task)->status)->toBe(TaskStatus::Todo)
        ->and((new Task)->priority)->toBe(TaskPriority::Low)
        ->and((new Transaction)->status)->toBe(TransactionStatus::Completed)
        ->and((new User)->type)->toBe(UserType::Human);
});

test('customers own polymorphic emails, phones and addresses', function () {
    $customer = Customer::factory()->create();

    Email::factory()->primary()->for($customer, 'mailable')->create();
    Phone::factory()->for($customer, 'phoneable')->create();
    Address::factory()->for($customer, 'addressable')->create();

    expect($customer->emails)->toHaveCount(1)
        ->and($customer->emails->first()->mailable->is($customer))->toBeTrue()
        ->and($customer->phones)->toHaveCount(1)
        ->and($customer->addresses->first()->country)->toBeInstanceOf(Country::class);
});

test('orders link items, rental details and tasks', function () {
    $order = Order::factory()->create();
    OrderItem::factory()->rental()->for($order)->create();
    RentalDetail::factory()->for($order)->create();
    Task::factory()->for($order)->create();

    expect($order->items)->toHaveCount(1)
        ->and($order->rentalDetail)->toBeInstanceOf(RentalDetail::class)
        ->and($order->tasks)->toHaveCount(1)
        ->and($order->user->orders->first()->is($order))->toBeTrue();
});

test('measurement templates order their fields through the pivot model', function () {
    $template = MeasurementTemplate::factory()->create();
    $bust = MeasurementField::factory()->create();
    $waist = MeasurementField::factory()->create();

    $template->fields()->attach($waist, ['position' => 2, 'is_required' => true]);
    $template->fields()->attach($bust, ['position' => 1, 'label' => 'Bust']);

    $fields = $template->fields()->get();

    expect($fields->pluck('id')->all())->toBe([$bust->id, $waist->id])
        ->and($fields->first()->templateField)->toBeInstanceOf(MeasurementTemplateField::class)
        ->and($fields->first()->templateField->label)->toBe('Bust')
        ->and($fields->last()->templateField->is_required)->toBeTrue();
});

test('measurement values belong to a set and a template field', function () {
    $templateField = MeasurementTemplateField::factory()->create();
    $set = MeasurementSet::factory()->for($templateField->template, 'template')->create();

    $value = MeasurementValue::factory()
        ->for($set)
        ->for($templateField, 'templateField')
        ->create();

    expect($set->values->first()->is($value))->toBeTrue()
        ->and($value->templateField->field->is($templateField->field))->toBeTrue();
});

test('measurement sets keep their template after it is soft deleted', function () {
    $set = MeasurementSet::factory()->create();

    $set->template->delete();

    expect($set->fresh()->template)->not->toBeNull();
});

test('vendors and vendor categories share the pivot table', function () {
    $vendor = Vendor::factory()->create();
    $category = VendorCategory::factory()->create();

    $vendor->categories()->attach($category);

    expect($category->vendors->first()->is($vendor))->toBeTrue();
});

test('media attaches to any model', function () {
    $product = Product::factory()->create();

    $attachment = MediaAttachment::factory()->for($product, 'attachable')->create(['collection' => 'gallery']);

    expect($attachment->attachable->is($product))->toBeTrue()
        ->and($attachment->media->attachments)->toHaveCount(1)
        ->and($attachment->updated_at)->toBeNull();
});

test('a product defaults to a quantity of one', function () {
    $product = Product::query()->create([
        'product_category_id' => ProductCategory::factory()->create()->id,
        'name' => 'Champagne veil',
    ]);

    expect($product->quantity)->toBe(1)
        ->and($product->fresh()->quantity)->toBe(1);
});
