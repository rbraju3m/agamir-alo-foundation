<?php

namespace App\Enums;

enum TransactionStatus: string
{
    case Draft = 'draft';
    case Posted = 'posted';
    case Reversed = 'reversed';
    case Cancelled = 'cancelled';

    /**
     * What counts in balances and reports (rule F2). A reversed entry still counts, together with its reversal.
     *
     * @return list<self>
     */
    public static function inLedger(): array
    {
        return [self::Posted, self::Reversed];
    }
}
