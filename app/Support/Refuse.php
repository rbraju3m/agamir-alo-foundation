<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** Stops a change that breaks a rule, with a message beside the field it is about. */
class Refuse
{
    public static function when(bool $broken, string $field, string $message): void
    {
        if ($broken) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
