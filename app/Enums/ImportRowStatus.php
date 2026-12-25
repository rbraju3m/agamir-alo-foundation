<?php

namespace App\Enums;

enum ImportRowStatus: string
{
    case Valid = 'valid';
    case Error = 'error';
    case Duplicate = 'duplicate';
    case Skipped = 'skipped';
    case Imported = 'imported';
}
