<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum PaymentMethod: string
{
    use HasLabel;

    case Cash = 'cash';
    case MobileMoney = 'mobile_money';
    case BankDeposit = 'bank_deposit';
}
