<?php

namespace App\Enums;

enum ProductStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
    case Damaged = 'damaged';
    case Retired = 'retired';
    case Sold = 'sold';
}
