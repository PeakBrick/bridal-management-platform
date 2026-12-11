<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum MeasurementSection: string
{
    use HasLabel;

    case UpperBody = 'upper_body';
    case LowerBody = 'lower_body';
    case FullLength = 'full_length';
}
