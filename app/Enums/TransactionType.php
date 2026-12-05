<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum TransactionType: string
{
    use HasLabel;

    case Income = 'income';
    case Expense = 'expense';

    /**
     * Badge variant used when displaying this value in the admin panel.
     */
    public function color(): string
    {
        return match ($this) {
            self::Income => 'success',
            self::Expense => 'danger',
        };
    }
}
