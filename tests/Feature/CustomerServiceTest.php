<?php

use App\Enums\CustomerType;
use App\Models\Address;
use App\Models\Country;
use App\Models\Customer;
use App\Services\CustomerService;

beforeEach(function () {
    $this->country = Country::query()->firstOrFail();
    $this->details = [
        'name' => 'Amara Nakato',
        'type' => CustomerType::Individual->value,
        'about' => '',
        'email' => 'amara@example.com',
        'phone' => '772123456',
        'phone_country_id' => $this->country->id,
    ];
});

test('a customer is saved with a primary email and phone', function () {
    $customer = app(CustomerService::class)->save(null, $this->details);

    expect($customer->about)->toBeNull()
        ->and($customer->emails)->toHaveCount(1)
        ->and($customer->emails->first()->email_address)->toBe('amara@example.com')
        ->and($customer->emails->first()->is_primary)->toBeTrue()
        ->and($customer->phones->first()->phone)->toBe('772123456')
        ->and($customer->phones->first()->country_id)->toBe($this->country->id);
});

test('saving again updates the primary contacts, and blank ones are removed', function () {
    $customerService = app(CustomerService::class);
    $customer = $customerService->save(null, $this->details);

    $customerService->save($customer, ['email' => 'new@example.com', 'phone' => ''] + $this->details);

    $customer->refresh();

    expect($customer->emails)->toHaveCount(1)
        ->and($customer->emails->first()->email_address)->toBe('new@example.com')
        ->and($customer->phones)->toHaveCount(0);
});

test('deleting a customer removes their contact details', function () {
    $customer = app(CustomerService::class)->save(null, $this->details);
    Address::factory()->for($customer, 'addressable')->create();

    app(CustomerService::class)->delete($customer);

    $this->assertModelMissing($customer);
    $this->assertDatabaseCount('emails', 0);
    $this->assertDatabaseCount('phones', 0);
    $this->assertDatabaseCount('addresses', 0);
});

test('the default phone country comes from the app settings', function () {
    config(['app.default_country' => $this->country->name]);

    expect(app(CustomerService::class)->defaultPhoneCountry()->is($this->country))->toBeTrue();

    config(['app.default_country' => 'Atlantis']);

    expect(app(CustomerService::class)->defaultPhoneCountry())->toBeNull();
});

test('customers can be saved without contacts', function () {
    $customer = app(CustomerService::class)->save(null, ['email' => null, 'phone' => null] + $this->details);

    expect(Customer::query()->count())->toBe(1)
        ->and($customer->emails)->toHaveCount(0);
});
