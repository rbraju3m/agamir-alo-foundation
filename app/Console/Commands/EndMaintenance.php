<?php

namespace App\Console\Commands;

use App\Services\Maintenance;
use Illuminate\Console\Command;

class EndMaintenance extends Command
{
    protected $signature = 'maintenance:off';

    protected $description = 'Turn off the maintenance mode that a Super Admin turned on in the application';

    public function handle(Maintenance $maintenance): int
    {
        $maintenance->stop();
        $this->info('Maintenance mode is off.');

        return self::SUCCESS;
    }
}
