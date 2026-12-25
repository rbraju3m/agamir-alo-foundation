<?php

namespace App\Support;

/** Taka with two decimals. Amounts are text such as "1500.00", and sums are made in whole paisa, never with floating point. */
class Money
{
    /** Above zero, at most two decimals, and small enough for the database. */
    public const ABOVE_ZERO = '/^(?!0+(\.0+)?$)\d{1,11}(\.\d{1,2})?$/';

    public const ZERO_OR_MORE = '/^\d{1,11}(\.\d{1,2})?$/';

    /** What someone typed, without commas, spaces or the taka sign, for validation to check. */
    public static function clean(?string $typed): ?string
    {
        $amount = preg_replace('/[\s,৳]+/u', '', Digits::toLatin((string) $typed)) ?? '';

        return $amount === '' ? null : $amount;
    }

    public static function toPaisa(string|int $amount): int
    {
        preg_match('/^(-?)(\d+)(?:\.(\d{1,2})0*)?$/', (string) $amount, $parts) || throw new \InvalidArgumentException("Not an amount: {$amount}");
        $paisa = (int) $parts[2] * 100 + (int) str_pad($parts[3] ?? '', 2, '0');

        return $parts[1] === '-' ? -$paisa : $paisa;
    }

    public static function fromPaisa(int $paisa): string
    {
        return sprintf('%s%d.%02d', $paisa < 0 ? '-' : '', intdiv(abs($paisa), 100), abs($paisa) % 100);
    }

    /** For a message, such as ৳1,25,000 or ৳১,২৫,০০০.৫০. */
    public static function show(int $paisa): string
    {
        [$taka, $rest] = explode('.', self::fromPaisa(abs($paisa)));
        $grouped = preg_replace('/(?<=\d)(?=(\d\d)*\d{3}$)/', ',', $taka);

        return Digits::show(($paisa < 0 ? '-' : '').'৳'.$grouped.($rest === '00' ? '' : ".{$rest}"));
    }

    /** For receipts, such as "One thousand five hundred taka only". */
    public static function inWords(string $amount, string $locale): string
    {
        $paisa = abs(self::toPaisa($amount));
        $taka = self::words(intdiv($paisa, 100), $locale);
        $rest = $paisa % 100;

        if ($locale === 'bn') {
            return "{$taka} টাকা".($rest > 0 ? ' '.self::words($rest, 'bn').' পয়সা' : '').' মাত্র';
        }

        return ucfirst("{$taka} taka".($rest > 0 ? ' and '.self::words($rest, 'en').' paisa' : '').' only');
    }

    private static function words(int $number, string $locale): string
    {
        $isBangla = $locale === 'bn';

        if ($number < 100) {
            return $isBangla ? self::BANGLA[$number] : self::english($number);
        }

        $parts = [];

        foreach ([[10_000_000, 'কোটি', 'crore'], [100_000, 'লাখ', 'lakh'], [1000, 'হাজার', 'thousand'], [100, 'শত', 'hundred']] as [$size, $bangla, $english]) {
            if ($number >= $size) {
                $count = self::words(intdiv($number, $size), $locale);
                $parts[] = $isBangla ? $count.($size === 100 ? '' : ' ').$bangla : "{$count} {$english}";
                $number %= $size;
            }
        }

        if ($number > 0) {
            $parts[] = self::words($number, $locale);
        }

        return implode(' ', $parts);
    }

    private static function english(int $number): string
    {
        $small = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

        if ($number < 20) {
            return $small[$number];
        }

        $tens = ['twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'][intdiv($number, 10) - 2];

        return $number % 10 === 0 ? $tens : "{$tens}-{$small[$number % 10]}";
    }

    /** Bangla has its own word for every number below a hundred. */
    private const BANGLA = [
        'শূন্য', 'এক', 'দুই', 'তিন', 'চার', 'পাঁচ', 'ছয়', 'সাত', 'আট', 'নয়',
        'দশ', 'এগারো', 'বারো', 'তেরো', 'চৌদ্দ', 'পনেরো', 'ষোলো', 'সতেরো', 'আঠারো', 'উনিশ',
        'বিশ', 'একুশ', 'বাইশ', 'তেইশ', 'চব্বিশ', 'পঁচিশ', 'ছাব্বিশ', 'সাতাশ', 'আটাশ', 'ঊনত্রিশ',
        'ত্রিশ', 'একত্রিশ', 'বত্রিশ', 'তেত্রিশ', 'চৌত্রিশ', 'পঁয়ত্রিশ', 'ছত্রিশ', 'সাঁইত্রিশ', 'আটত্রিশ', 'ঊনচল্লিশ',
        'চল্লিশ', 'একচল্লিশ', 'বিয়াল্লিশ', 'তেতাল্লিশ', 'চুয়াল্লিশ', 'পঁয়তাল্লিশ', 'ছেচল্লিশ', 'সাতচল্লিশ', 'আটচল্লিশ', 'ঊনপঞ্চাশ',
        'পঞ্চাশ', 'একান্ন', 'বায়ান্ন', 'তিপ্পান্ন', 'চুয়ান্ন', 'পঞ্চান্ন', 'ছাপ্পান্ন', 'সাতান্ন', 'আটান্ন', 'ঊনষাট',
        'ষাট', 'একষট্টি', 'বাষট্টি', 'তেষট্টি', 'চৌষট্টি', 'পঁয়ষট্টি', 'ছেষট্টি', 'সাতষট্টি', 'আটষট্টি', 'ঊনসত্তর',
        'সত্তর', 'একাত্তর', 'বাহাত্তর', 'তিয়াত্তর', 'চুয়াত্তর', 'পঁচাত্তর', 'ছিয়াত্তর', 'সাতাত্তর', 'আটাত্তর', 'ঊনআশি',
        'আশি', 'একাশি', 'বিরাশি', 'তিরাশি', 'চুরাশি', 'পঁচাশি', 'ছিয়াশি', 'সাতাশি', 'আটাশি', 'ঊননব্বই',
        'নব্বই', 'একানব্বই', 'বিরানব্বই', 'তিরানব্বই', 'চুরানব্বই', 'পঁচানব্বই', 'ছিয়ানব্বই', 'সাতানব্বই', 'আটানব্বই', 'নিরানব্বই',
    ];
}
