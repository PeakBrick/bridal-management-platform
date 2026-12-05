<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ProductLocation: string
{
    use HasLabel;

    case InStore = 'in_store';
    case AtTailor = 'at_tailor';
    case RentedOut = 'rented_out';
    case AwaitingCleaning = 'awaiting_cleaning';
    case TakenForCleaning = 'taken_for_cleaning';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::InStore => 'success',
            self::AtTailor => 'info',
            self::RentedOut => 'brand',
            self::AwaitingCleaning => 'warning',
            self::TakenForCleaning => 'warning',
        };
    }
}
