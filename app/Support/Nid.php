<?php

namespace App\Support;

/** Bangladeshi NID numbers have 10, 13 or 17 digits. */
class Nid
{
    public const PATTERN = '/^(\d{10}|\d{13}|\d{17})$/';

    public static function clean(?string $typed): ?string
    {
        $number = preg_replace('/[\s\-]+/', '', Digits::toLatin((string) $typed)) ?? '';

        return $number === '' ? null : $number;
    }
}
