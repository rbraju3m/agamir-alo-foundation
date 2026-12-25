<?php

namespace App\Models;

use App\Models\Concerns\TracksUsers;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * The calculated balance beside a bank statement or counted cash (rule F26). It changes no money.
 *
 * @property CarbonInterface $created_at
 */
class AccountReconciliation extends Model
{
    use TracksUsers;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['as_of' => 'immutable_date', 'statement_balance' => 'decimal:2', 'book_balance' => 'decimal:2', 'difference' => 'decimal:2'];
    }
}
