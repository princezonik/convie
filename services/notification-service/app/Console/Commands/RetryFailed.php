<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Support\Notifier;
use Illuminate\Console\Command;

class RetryFailed extends Command
{
    protected $signature = 'notifications:retry';

    protected $description = 'Retry emails and SMS that failed to send';

    public function handle(Notifier $notifier): int
    {
        $rows = Notification::where('status', 'failed')->where('attempts', '<', Notifier::MAX_ATTEMPTS)
            ->where('updated_at', '<', now()->subMinutes(2))->limit(200)->get();

        $sent = $rows->filter(fn ($row) => $notifier->retry($row))->count();
        $this->info("Retried {$rows->count()}, sent {$sent}.");

        return self::SUCCESS;
    }
}
