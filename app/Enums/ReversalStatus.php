<?php

namespace App\Enums;

enum ReversalStatus: string
{
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Refused = 'refused';
}
