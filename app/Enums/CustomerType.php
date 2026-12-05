<?php

namespace App\Enums;

enum CustomerType: string
{
    case Individual = 'individual';
    case ServiceProvider = 'service_provider';
}
