<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum UserType: string
{
    use HasLabel;

    case Human = 'human';
    case Bot = 'bot';
}
