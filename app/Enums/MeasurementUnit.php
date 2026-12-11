<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum MeasurementUnit: string
{
    use HasLabel;

    case Centimeter = 'cm';
    case Inch = 'in';
}
