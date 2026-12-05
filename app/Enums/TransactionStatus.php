<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TransactionStatus: string
{
    use HasLabel;

    case Pending = 'pending';
    case Completed = 'completed';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Completed => 'success',
        };
    }
}
