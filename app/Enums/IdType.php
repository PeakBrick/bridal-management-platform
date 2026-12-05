<?php

namespace App\Enums;

enum IdType: string
{
    case NationalId = 'national_id';
    case DriversLicense = 'drivers_license';
    case Passport = 'passport';
    case Other = 'other';
}
