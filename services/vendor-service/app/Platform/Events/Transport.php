<?php

namespace App\Platform\Events;

interface Transport
{
    public function publish(array $envelope): void;

    public function ensureGroup(string $group): void;

    /** @return array<string, array> stream message id => envelope */
    public function read(string $group, string $consumer, int $count, int $blockMs): array;

    public function ack(string $group, string $messageId): void;

    /**
     * Messages delivered but not acknowledged for longer than $minIdleMs.
     *
     * @return array<string, array{envelope: array, deliveries: int}>
     */
    public function reclaim(string $group, string $consumer, int $minIdleMs, int $count): array;

    public function deadLetter(string $group, array $envelope, string $error): void;
}
