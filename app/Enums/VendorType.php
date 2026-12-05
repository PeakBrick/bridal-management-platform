<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum VendorType: string
{
    use HasLabel;

    case Company = 'company';
    case Individual = 'individual';
}
