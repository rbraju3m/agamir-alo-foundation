<?php

namespace App\Console\Commands;

use App\Services\Ledger;
use Illuminate\Console\Command;

class CheckLedger extends Command
{
    protected $signature = 'ledger:check';

    protected $description = 'Check that all balances, transfers, reversals and receipt numbers agree';

    public function handle(Ledger $ledger): int
    {
        $problems = $ledger->problems();
        array_map($this->error(...), $problems);

        if ($problems === []) {
            $this->info('The ledger is in order.');
        }

        return $problems === [] ? self::SUCCESS : self::FAILURE;
    }
}
