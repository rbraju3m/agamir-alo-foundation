<?php

namespace App\Support;

/** Cleans what people type, so Bangla digits work everywhere. */
class Digits
{
    private const BANGLA = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

    private const LATIN = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    public static function toLatin(string $text): string
    {
        return str_replace(self::BANGLA, self::LATIN, $text);
    }

    /** For a number inside a message, in the digits of the reader's language. */
    public static function show(int|string $number): string
    {
        return app()->getLocale() === 'bn' ? str_replace(self::LATIN, self::BANGLA, (string) $number) : (string) $number;
    }

    /** A Bangladeshi mobile number as 01XXXXXXXXX. Anything else comes back cleaned but unchanged, for validation to refuse. */
    public static function mobile(?string $typed): ?string
    {
        $number = preg_replace('/[\s\-()]+/', '', self::toLatin(trim((string) $typed))) ?? '';

        return $number === '' ? null : (preg_replace('/^(?:\+|00)?88(?=01)/', '', $number) ?? $number);
    }
}
