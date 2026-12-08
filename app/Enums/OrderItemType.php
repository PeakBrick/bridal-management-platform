<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum OrderItemType: string
{
    use HasLabel;

    case Sale = 'sale';
    case Hire = 'hire';
}
