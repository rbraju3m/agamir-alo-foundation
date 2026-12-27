<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Values as people read them, in their language, for what is drawn on the server. The screens use resources/js/lib/i18n.ts. */
class Show
{
    public static function digits(int|string $number): string
    {
        return Digits::show($number);
    }

    public static function money(string $amount): string
    {
        // The minus sign is as wide as a digit, and a hyphen is easily missed.
        return str_replace('-', '−', Money::show(Money::toPaisa($amount)));
    }

    /** Such as 1,250 without a taka sign. */
    public static function number(int|string $number): string
    {
        return str_replace('৳', '', self::money((string) $number));
    }

    /** Such as "25 Dec 2026". */
    public static function date(string $date): string
    {
        return self::in($date, app()->getLocale() === 'bn' ? 'D MMM, YYYY' : 'D MMM YYYY');
    }

    /** Such as "December 2026". */
    public static function month(string $month): string
    {
        return self::in($month, 'MMMM YYYY');
    }

    /** Such as "Dec". */
    public static function shortMonth(string $month): string
    {
        return self::in($month, 'MMM');
    }

    public static function now(): string
    {
        return self::date(today()->toDateString()).', '.self::digits(now()->format('g:i A'));
    }

    private static function in(string $moment, string $format): string
    {
        // Carbon still ends January the old way, which the screens do not.
        return preg_replace('/^(.*জানু.*)রী/u', '$1রি', Digits::show(CarbonImmutable::parse($moment)->locale(app()->getLocale())->isoFormat($format))) ?? $moment;
    }
}
