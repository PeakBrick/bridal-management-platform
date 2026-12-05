<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum CustomerType: string
{
    use HasLabel;

    case Individual = 'individual';
    case ServiceProvider = 'service_provider';
}
