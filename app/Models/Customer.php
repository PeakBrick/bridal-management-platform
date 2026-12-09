<?php

namespace App\Models;

use App\Enums\CustomerType;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property string $name
 * @property CustomerType $type
 * @property string|null $about
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'type', 'about'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    const string MORPH_ALIAS = 'customer';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => 'individual',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
        ];
    }

    /**
     * Eager loads the customer's emails and phones (with their country), primary ones first.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withPrimaryContacts(Builder $query): void
    {
        $query->with([
            'emails' => fn ($query) => $query->orderByDesc('is_primary'),
            'phones' => fn ($query) => $query->with('country')->orderByDesc('is_primary'),
        ]);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return MorphMany<Email, $this>
     */
    public function emails(): MorphMany
    {
        return $this->morphMany(Email::class, 'mailable');
    }

    /**
     * @return MorphMany<Phone, $this>
     */
    public function phones(): MorphMany
    {
        return $this->morphMany(Phone::class, 'phoneable');
    }

    /**
     * @return MorphMany<Address, $this>
     */
    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }
}
