<?php

namespace App\Enums;

enum ProductLocation: string
{
    case InStore = 'in_store';
    case AtTailor = 'at_tailor';
    case RentedOut = 'rented_out';
    case AwaitingCleaning = 'awaiting_cleaning';
    case TakenForCleaning = 'taken_for_cleaning';
}
