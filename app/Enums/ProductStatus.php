<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum ProductStatus: string
{
    use HasLabel;

    case Active = 'active';
    case Archived = 'archived';
    case Damaged = 'damaged';
    case Retired = 'retired';
    case Sold = 'sold';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Archived => 'neutral',
            self::Damaged => 'danger',
            self::Retired => 'neutral',
            self::Sold => 'brand',
        };
    }
}
