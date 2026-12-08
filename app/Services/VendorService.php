<?php

namespace App\Services;

use App\Enums\VendorType;
use App\Models\Vendor;
use Illuminate\Support\Facades\DB;

/**
 * Saves, activates and removes vendors.
 */
class VendorService
{
    /**
     * Creates the vendor, or updates `$vendor`, and sets its categories to exactly `$categoryIds`.
     *
     * @param  array{name: string, type: VendorType|string, tax_number: string|null, payment_details: string|null, is_active: bool, notes: string|null}  $details
     * @param  array<int, int|string>  $categoryIds
     */
    public function save(?Vendor $vendor, array $details, array $categoryIds): Vendor
    {
        return DB::transaction(function () use ($vendor, $details, $categoryIds): Vendor {
            $vendor ??= new Vendor;

            $vendor->fill([
                'name' => $details['name'],
                'type' => $details['type'],
                'tax_number' => filled($details['tax_number']) ? $details['tax_number'] : null,
                'payment_details' => filled($details['payment_details']) ? $details['payment_details'] : null,
                'is_active' => $details['is_active'],
                'notes' => filled($details['notes']) ? $details['notes'] : null,
            ])->save();

            $vendor->categories()->sync($categoryIds);

            return $vendor;
        });
    }

    public function toggleActive(Vendor $vendor): Vendor
    {
        $vendor->update(['is_active' => ! $vendor->is_active]);

        return $vendor;
    }

    public function delete(Vendor $vendor): void
    {
        $vendor->delete();
    }
}
