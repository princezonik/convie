<?php

namespace App\Platform\Events;

/**
 * For tests and local runs without Redis: keeps published events in memory.
 */
class InMemoryTransport implements Transport
{
    public array $published = [];

    public function publish(array $envelope): void { $this->published[] = $envelope; }
    public function ensureGroup(string $group): void {}
    public function read(string $group, string $consumer, int $count, int $blockMs): array { return []; }
    public function ack(string $group, string $messageId): void {}
    public function reclaim(string $group, string $consumer, int $minIdleMs, int $count): array { return []; }
    public function deadLetter(string $group, array $envelope, string $error): void {}
}
