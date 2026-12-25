<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Uploaded = 'uploaded';
    case Checked = 'checked';
    case Accepted = 'accepted';
    case Reversed = 'reversed';
    case Discarded = 'discarded';
}
