<?php

namespace App\Services\Reports;

use App\Enums\TransactionStatus;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Reports that belong together and open with the same permission. */
abstract class Group
{
    /** Money that came in or went out, as the ledger counts it. A reversal takes away what it reverses. */
    protected const INCOME = "coalesce(sum(if(transactions.type = 'income', effect, 0)), 0)";

    protected const EXPENSE = "coalesce(sum(if(transactions.type = 'expense', -effect, 0)), 0)";

    /** An entry and its reversal are no entry together. */
    protected const COUNT = 'coalesce(sum(if(is_reversal, -1, 1)), 0)';

    /** @return array<string, string> The title of each report by its name in the address */
    abstract public function titles(): array;

    abstract public function make(string $name, Asked $asked): Report;

    /** The name in the reader's language. */
    protected function name(?string $bangla, ?string $english): string
    {
        return (string) (app()->getLocale() === 'bn' ? $bangla ?? $english : $english ?? $bangla);
    }

    /** The same, inside a query. The table is never something that a person typed. */
    protected function nameIn(string $table): string
    {
        return app()->getLocale() === 'bn' ? "{$table}.name_bn" : "coalesce({$table}.name_en, {$table}.name_bn)";
    }

    /** Entries that count, between two days. Every sum of money starts here, so the reports agree with the ledger. */
    protected function entries(string $from, string $to): Builder
    {
        return DB::table('transactions')->whereIn('transactions.status', array_column(TransactionStatus::inLedger(), 'value'))->whereBetween('transaction_date', [$from, $to]);
    }

    /** @param  iterable<string|int|null>  $amounts */
    protected function sum(iterable $amounts): string
    {
        $paisa = 0;

        foreach ($amounts as $amount) {
            $paisa += $amount === null ? 0 : Money::toPaisa($amount);
        }

        return Money::fromPaisa($paisa);
    }

    protected function minus(string|int $from, string|int ...$amounts): string
    {
        return Money::fromPaisa(Money::toPaisa($from) - array_sum(array_map(Money::toPaisa(...), $amounts)));
    }

    protected function dayBefore(string $day): string
    {
        return today()->parse($day)->subDay()->toDateString();
    }
}
