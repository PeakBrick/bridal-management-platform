<?php

namespace App\Models;

use App\Enums\IdType;
use Carbon\CarbonImmutable;
use Database\Factories\RentalDetailFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $order_id
 * @property IdType $id_type
 * @property CarbonImmutable $rental_start_date
 * @property CarbonImmutable $rental_end_date
 * @property CarbonImmutable|null $actual_return_date
 * @property string $security_deposit_amount
 * @property string|null $security_deposit_refunded_amount
 * @property CarbonImmutable|null $security_deposit_refunded_at
 */
#[Fillable([
    'order_id',
    'id_type',
    'rental_start_date',
    'rental_end_date',
    'actual_return_date',
    'security_deposit_amount',
    'security_deposit_refunded_amount',
    'security_deposit_refunded_at',
])]
#[WithoutTimestamps]
class RentalDetail extends Model
{
    /** @use HasFactory<RentalDetailFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id_type' => IdType::class,
            'rental_start_date' => 'date',
            'rental_end_date' => 'date',
            'actual_return_date' => 'date',
            'security_deposit_amount' => 'decimal:2',
            'security_deposit_refunded_amount' => 'decimal:2',
            'security_deposit_refunded_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
