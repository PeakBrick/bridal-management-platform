<?php

use App\Enums\ProductLocation;
use App\Models\Product;
use App\Models\RentalDetail;
use App\Models\Transaction;
use App\Services\DashboardMetrics;

test('revenue is compared with last month', function () {
    $this->travelTo(now()->setDate(2026, 12, 15));

    Transaction::factory()->income()->create(['amount' => 300, 'transaction_date' => '2026-12-02']);
    Transaction::factory()->income()->create(['amount' => 200, 'transaction_date' => '2026-11-10']);
    Transaction::factory()->income()->pending()->create(['amount' => 999, 'transaction_date' => '2026-12-03']);

    $stats = app(DashboardMetrics::class)->stats();

    expect($stats['revenue'])->toBe(300.0)
        ->and($stats['revenueTrend'])->toBe(50.0);
});

test('there is no trend when last month had nothing to compare with', function () {
    expect(app(DashboardMetrics::class)->stats()['revenueTrend'])->toBeNull();
});

test('rentals still out are counted as active and overdue', function () {
    RentalDetail::factory()->create(['rental_start_date' => today()->subDays(5), 'rental_end_date' => today()->subDay()]);
    RentalDetail::factory()->create(['rental_start_date' => today()->subDay(), 'rental_end_date' => today()->addDays(2)]);
    RentalDetail::factory()->returned()->create();

    $stats = app(DashboardMetrics::class)->stats();

    expect($stats['activeRentals'])->toBe(2)
        ->and($stats['overdueRentals'])->toBe(1);
});

test('cash flow has one point per day in the range', function () {
    Transaction::factory()->income()->create(['amount' => 120, 'transaction_date' => today()]);
    Transaction::factory()->expense()->create(['amount' => 20, 'transaction_date' => today()->subDays(2)]);

    $cashFlow = app(DashboardMetrics::class)->cashFlow(7);

    expect($cashFlow['labels'])->toHaveCount(7)
        ->and($cashFlow['income'][6])->toBe(120.0)
        ->and($cashFlow['expenses'][4])->toBe(20.0)
        ->and($cashFlow['totalIncome'])->toBe(120.0)
        ->and($cashFlow['totalExpenses'])->toBe(20.0);
});

test('utilisation is the share of active products rented out', function () {
    Product::factory()->count(3)->create();
    Product::factory()->rentedOut()->create();

    $metrics = app(DashboardMetrics::class);

    expect($metrics->utilisation($metrics->inventoryByLocation()))->toBe(25.0)
        ->and(collect($metrics->inventoryByLocation())->firstWhere('location', ProductLocation::InStore->value)['value'])->toBe(3)
        ->and($metrics->utilisation([]))->toBe(0.0);
});
