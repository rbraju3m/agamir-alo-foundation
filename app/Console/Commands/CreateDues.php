<?php

namespace App\Console\Commands;

use App\Services\Fees;
use Illuminate\Console\Command;

class CreateDues extends Command
{
    protected $signature = 'fees:create-dues';

    protected $description = 'Charge the monthly fee for every month that is missing. Safe to repeat';

    public function handle(Fees $fees): int
    {
        $this->info("Months charged: {$fees->createDues()}");

        return self::SUCCESS;
    }
}
