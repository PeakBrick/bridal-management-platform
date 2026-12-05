<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabel;

enum IdType: string
{
    use HasLabel;

    case NationalId = 'national_id';
    case DriversLicense = 'drivers_license';
    case Passport = 'passport';
    case Other = 'other';
}
