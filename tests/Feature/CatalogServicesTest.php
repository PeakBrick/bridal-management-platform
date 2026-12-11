<?php

use App\Enums\OrderStatus;
use App\Enums\ProductLocation;
use App\Enums\ProductStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\OrderService;
use App\Services\ProductCategoryService;
use App\Services\ProductService;

test('a product is saved with a blank rent price stored as null', function () {
    $category = ProductCategory::factory()->create();

    $product = app(ProductService::class)->save(null, [
        'name' => 'Ivory lace gown',
        'product_category_id' => $category->id,
        'suggested_rent_amount' => '',
        'quantity' => '2',
        'status' => ProductStatus::Active->value,
        'current_location' => ProductLocation::InStore->value,
    ]);

    expect($product->exists)->toBeTrue()
        ->and($product->suggested_rent_amount)->toBeNull()
        ->and($product->quantity)->toBe(2);
});

test('a product qr code is an inline svg unique to the product', function () {
    [$first, $second] = Product::factory()->count(2)->create();
    $productService = app(ProductService::class);

    expect($productService->qrCodeSvg($first))->toStartWith('<svg')
        ->not->toContain('<?xml')
        ->not->toBe($productService->qrCodeSvg($second));
});

test('a product on an order cannot be deleted', function () {
    $item = OrderItem::factory()->create();
    $productService = app(ProductService::class);

    expect($productService->canDelete($item->product))->toBeFalse()
        ->and(fn () => $productService->delete($item->product))->toThrow(DomainException::class);

    $this->assertModelExists($item->product);
});

test('a product with no orders can be deleted', function () {
    $product = Product::factory()->create();

    app(ProductService::class)->delete($product);

    $this->assertModelMissing($product);
});

test('a category with products cannot be deleted', function () {
    $product = Product::factory()->create();
    $categoryService = app(ProductCategoryService::class);

    expect(fn () => $categoryService->delete($product->category))->toThrow(DomainException::class);

    $empty = $categoryService->save(null, '  Veils  ', null);

    expect($empty->name)->toBe('Veils');

    $categoryService->delete($empty);

    $this->assertModelMissing($empty);
});

test('only active products with stock can be ordered', function (array $attributes, bool $orderable) {
    $product = Product::factory()->create($attributes);

    expect(app(OrderService::class)->isOrderable($product))->toBe($orderable);
})->with([
    'active with stock' => [['quantity' => 1], true],
    'out of stock' => [['quantity' => 0], false],
    'retired' => [['status' => ProductStatus::Retired], false],
]);

test('order counts are grouped by status', function () {
    Order::factory()->count(2)->create();
    Order::factory()->completed()->create();

    expect(app(OrderService::class)->countsByStatus())->toMatchArray([
        '' => 3,
        OrderStatus::Pending->value => 2,
        OrderStatus::Completed->value => 1,
        OrderStatus::Cancelled->value => 0,
    ]);
});
