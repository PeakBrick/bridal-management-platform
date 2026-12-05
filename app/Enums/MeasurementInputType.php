<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum MeasurementInputType: string
{
    use HasLabel;

    case Number = 'number';
    case Text = 'text';
    case Select = 'select';
    case Boolean = 'boolean';
}
