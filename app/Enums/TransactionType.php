<?php

namespace App\Enums;

/** Membership fees and donations are categories of income, not types. */
enum TransactionType: string
{
    case Income = 'income';
    case Expense = 'expense';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';

    public function isTransfer(): bool
    {
        return $this === self::TransferIn || $this === self::TransferOut;
    }
}
