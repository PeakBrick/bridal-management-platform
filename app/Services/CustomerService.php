<?php

namespace App\Services;

use App\Enums\CustomerType;
use App\Models\Country;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Saves and removes customers together with their primary email and phone number.
 */
class CustomerService
{
    /**
     * Creates the customer, or updates `$customer`, and keeps its primary email and phone in step.
     * A blank email or phone removes the primary one.
     *
     * @param  array{name: string, type: CustomerType|string, about: string|null, email: string|null, phone: string|null, phone_country_id: int|string|null}  $details
     *
     * @throws Throwable
     */
    public function save(?Customer $customer, array $details): Customer
    {
        return DB::transaction(function () use ($customer, $details): Customer {
            $customer ??= new Customer;

            $customer->fill([
                'name' => $details['name'],
                'type' => $details['type'],
                'about' => filled($details['about']) ? $details['about'] : null,
            ])->save();

            $this->syncPrimary($customer->emails(), 'email_address', $details['email']);
            $this->syncPrimary($customer->phones(), 'phone', $details['phone'], ['country_id' => $details['phone_country_id']]);

            return $customer;
        });
    }

    /**
     * Deletes the customer along with their emails, phones and addresses.
     *
     * @throws Throwable
     */
    public function delete(Customer $customer): void
    {
        DB::transaction(function () use ($customer): void {
            $customer->emails()->delete();
            $customer->phones()->delete();
            $customer->addresses()->delete();
            $customer->delete();
        });
    }

    /**
     * Customers whose name, email or phone number contains the search, newest first, with their primary contact details.
     *
     * @return Collection<int, Customer>
     */
    public function search(string $search, int $limit): Collection
    {
        $term = trim($search);

        if ($term === '') {
            return new Collection;
        }

        return Customer::query()
            ->withPrimaryContacts()
            ->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhereRelation('emails', 'email_address', 'like', "%{$term}%")
                ->orWhereRelation('phones', 'phone', 'like', "%{$term}%"))
            ->latest()
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Dial code options for phone number inputs, keyed by country id, e.g. "Uganda (+256)".
     *
     * @return array<int, string>
     */
    public function phoneCountryOptions(): array
    {
        return Country::query()
            ->orderBy('name')
            ->get(['id', 'name', 'dial_code'])
            ->mapWithKeys(fn (Country $country): array => [$country->id => "{$country->name} ({$country->dial_code})"])
            ->all();
    }

    /**
     * The country new phone numbers default to, from the `app.default_country` setting.
     */
    public function defaultPhoneCountry(): ?Country
    {
        return Country::query()->where('name', config('app.default_country'))->first();
    }

    /**
     * Creates, updates or removes the primary contact record of a polymorphic relation.
     *
     * @template TRelatedModel of Model
     *
     * @param  MorphMany<TRelatedModel, Customer>  $relation
     * @param  array<string, mixed>  $extraAttributes
     */
    private function syncPrimary(MorphMany $relation, string $column, ?string $value, array $extraAttributes = []): void
    {
        $contact = $relation->first();

        if (blank($value)) {
            $contact?->delete();

            return;
        }

        if ($contact) {
            $contact->update([$column => $value, 'is_primary' => true, ...$extraAttributes]);

            return;
        }

        $relation->create([$column => $value, 'is_primary' => true, ...$extraAttributes]);
    }
}
