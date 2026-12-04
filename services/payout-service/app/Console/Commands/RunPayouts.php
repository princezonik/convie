<?php

namespace App\Console\Commands;

use App\Support\PayoutRun;
use Illuminate\Console\Command;

class RunPayouts extends Command
{
    protected $signature = 'payouts:run';

    protected $description = 'Pay every eligible vendor their available balance';

    public function handle(PayoutRun $run): int
    {
        $payouts = $run->run();
        $this->info('Started '.count($payouts).' payouts.');

        return self::SUCCESS;
    }
}
