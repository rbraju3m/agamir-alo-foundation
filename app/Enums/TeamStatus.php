<?php

namespace App\Enums;

enum TeamStatus: string
{
    case Forming = 'forming';
    case Active = 'active';
    case Inactive = 'inactive';
}
