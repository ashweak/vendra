<?php

namespace App\Console\Commands;

use App\Control\PendingActions;
use Illuminate\Console\Command;

class ControlRunPending extends Command
{
    protected $signature = 'control:run-pending';

    protected $description = 'Run Vendra Control changes whose waiting time is over';

    public function handle(): int
    {
        $n = PendingActions::runDue(true);
        $this->info("Ran {$n} change(s).");

        return self::SUCCESS;
    }
}
