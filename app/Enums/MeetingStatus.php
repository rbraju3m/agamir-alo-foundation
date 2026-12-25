<?php

namespace App\Enums;

/** A meeting becomes Held when its attendance is recorded. */
enum MeetingStatus: string
{
    case Planned = 'planned';
    case Held = 'held';
    case Cancelled = 'cancelled';
}
