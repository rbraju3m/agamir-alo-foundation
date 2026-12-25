<?php

namespace App\Http\Controllers\Finance;

use App\Enums\TransactionType;

class IncomeController extends EntryController
{
    protected function type(): TransactionType
    {
        return TransactionType::Income;
    }
}
