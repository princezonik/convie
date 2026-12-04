<?php

namespace App\Platform\Console;

use App\Platform\Events\EventDispatcher;
use App\Platform\Events\OutboxRelay;
use App\Platform\Events\Transport;
use App\Platform\Http\RequestId;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

/**
 * The one background process each service runs:
 * relay the outbox, consume events, and run the scheduler once a minute.
 */
class PlatformWork extends Command
{
    protected $signature = 'platform:work
        {--once : Run a single loop and exit}
        {--block=1000 : Milliseconds to wait for new events}
        {--no-schedule : Do not run the scheduler}';

    protected $description = 'Relay the outbox, consume events and run scheduled tasks';

    private const MAX_DELIVERIES = 5;
    private const RECLAIM_IDLE_MS = 60_000;

    private bool $running = true;

    public function handle(Transport $transport, OutboxRelay $relay, EventDispatcher $dispatcher): int
    {
        $group = (string) config('platform.service');
        $consumer = $group.'-'.gethostname().'-'.getmypid();
        $transport->ensureGroup($group);

        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            pcntl_signal(SIGTERM, fn () => $this->running = false);
            pcntl_signal(SIGINT, fn () => $this->running = false);
        }

        $this->info("platform:work started for '{$group}'");
        $lastReclaim = 0;
        $lastScheduleMinute = null;

        do {
            $relay->relay();

            foreach ($transport->read($group, $consumer, 20, (int) $this->option('block')) as $id => $envelope) {
                $this->process($transport, $dispatcher, $group, $id, $envelope, 1);
            }

            if (time() - $lastReclaim >= 30) {
                $lastReclaim = time();

                foreach ($transport->reclaim($group, $consumer, self::RECLAIM_IDLE_MS, 50) as $id => $message) {
                    $this->process($transport, $dispatcher, $group, $id, $message['envelope'], $message['deliveries']);
                }
            }

            $minute = date('YmdHi');
            if (! $this->option('no-schedule') && $minute !== $lastScheduleMinute) {
                $lastScheduleMinute = $minute;
                Artisan::call('schedule:run');
            }

            $relay->relay();
        } while ($this->running && ! $this->option('once'));

        return self::SUCCESS;
    }

    private function process(Transport $transport, EventDispatcher $dispatcher, string $group, string $id, array $envelope, int $deliveries): void
    {
        RequestId::set($envelope['request_id'] ?? null);
        Log::withContext(['request_id' => RequestId::current(), 'event_id' => $envelope['id'] ?? null, 'event_type' => $envelope['type'] ?? null]);

        if ($deliveries > self::MAX_DELIVERIES) {
            $transport->deadLetter($group, $envelope, 'Exceeded '.self::MAX_DELIVERIES.' deliveries');
            $transport->ack($group, $id);
            Log::error('Event moved to dead letter stream', ['event_type' => $envelope['type'] ?? null]);

            return;
        }

        try {
            $result = $dispatcher->dispatch($envelope);
            $transport->ack($group, $id);

            if ($result !== EventDispatcher::IGNORED) {
                $this->line(sprintf('%s %s %s', $result, $envelope['type'] ?? '?', $envelope['id'] ?? ''));
            }
        } catch (\Throwable $e) {
            // Not acknowledged: it will be reclaimed and retried.
            report($e);
            $this->error(sprintf('failed %s: %s', $envelope['type'] ?? '?', $e->getMessage()));
        }
    }
}
