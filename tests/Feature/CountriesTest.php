<?php

use App\Models\Country;

test('the migration seeds every country with a dial code', function () {
    expect(Country::query()->count())->toBe(197)
        ->and(Country::query()->where('dial_code', 'not like', '+%')->exists())->toBeFalse()
        ->and(Country::query()->where('name', 'Uganda')->value('dial_code'))->toBe('+256')
        ->and(Country::query()->where('name', 'United Kingdom')->value('dial_code'))->toBe('+44');
});

test('the factory creates a country without clashing with seeded countries', function () {
    $country = Country::factory()->create();

    expect($country->dial_code)->toStartWith('+')
        ->and(Country::query()->count())->toBe(198);
});
