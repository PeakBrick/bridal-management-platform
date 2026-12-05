<?php

namespace App\Enums;

enum OrderItemType: string
{
    case Sale = 'sale';
    case Rental = 'rental';
}
