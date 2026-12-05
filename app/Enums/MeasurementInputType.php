<?php

namespace App\Enums;

enum MeasurementInputType: string
{
    case Number = 'number';
    case Text = 'text';
    case Select = 'select';
    case Boolean = 'boolean';
}
