<?php

namespace App\Console\Commands;

use App\Services\Billing;
use Illuminate\Console\Command;

class BillingRun extends Command
{
    protected $signature = 'vendra:billing';

    protected $description = 'Plan reminders, grace periods and moves to Libre (safe to run any time)';

    public function handle(): int
    {
        if (config('vendra.public_demo')) {
            $this->info('Public demo: plans never lapse.');

            return self::SUCCESS;
        }
        $r = Billing::run(true);
        $this->info("Reminded {$r['reminded']}, overdue {$r['overdue']}, moved to Libre {$r['libre']}.");

        return self::SUCCESS;
    }
}
