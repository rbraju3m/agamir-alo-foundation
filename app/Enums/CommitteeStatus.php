<?php

namespace App\Enums;

enum CommitteeStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Ended = 'ended';
}
