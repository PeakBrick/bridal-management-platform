<?php

use App\Enums\VendorType;
use App\Models\Vendor;
use App\Models\VendorCategory;
use App\Services\VendorService;

test('a vendor is saved with exactly the chosen categories', function () {
    [$tailoring, $cleaning, $flowers] = VendorCategory::factory()->count(3)->create();
    $vendorService = app(VendorService::class);
    $details = [
        'name' => 'Kampala Dry Cleaners',
        'type' => VendorType::Company->value,
        'tax_number' => '',
        'payment_details' => '',
        'is_active' => true,
        'notes' => '',
    ];

    $vendor = $vendorService->save(null, $details, [$tailoring->id, $cleaning->id]);

    expect($vendor->tax_number)->toBeNull()
        ->and($vendor->categories->pluck('id')->sort()->values()->all())->toBe([$tailoring->id, $cleaning->id]);

    $vendorService->save($vendor, $details, [$flowers->id]);

    expect($vendor->fresh()->categories->pluck('id')->all())->toBe([$flowers->id]);
});

test('a vendor can be switched between active and inactive', function () {
    $vendor = Vendor::factory()->create(['is_active' => true]);

    expect(app(VendorService::class)->toggleActive($vendor)->is_active)->toBeFalse()
        ->and(app(VendorService::class)->toggleActive($vendor)->is_active)->toBeTrue();
});
