<?php

namespace App\Platform\Events;

use Redis;

/**
 * One Redis Stream for all events; each service reads it through its own consumer group.
 */
class RedisStreamTransport implements Transport
{
    private ?Redis $redis = null;

    public function __construct(
        private readonly array $connection,
        private readonly string $stream,
        private readonly string $deadStream,
        private readonly int $maxLength,
    ) {}

    private function redis(): Redis
    {
        if ($this->redis) {
            return $this->redis;
        }

        $redis = new Redis;
        $redis->connect($this->connection['host'], (int) $this->connection['port'], 2.0);

        if (! empty($this->connection['password'])) {
            $redis->auth($this->connection['password']);
        }

        $redis->select((int) ($this->connection['database'] ?? 0));
        $redis->setOption(Redis::OPT_READ_TIMEOUT, -1);

        return $this->redis = $redis;
    }

    public function publish(array $envelope): void
    {
        $id = $this->redis()->xAdd($this->stream, '*', [
            'type' => $envelope['type'],
            'envelope' => json_encode($envelope, JSON_THROW_ON_ERROR),
        ], $this->maxLength, true);

        if ($id === false) {
            throw new \RuntimeException('Redis XADD failed: '.$this->redis()->getLastError());
        }
    }

    public function ensureGroup(string $group): void
    {
        try {
            // Start at 0 so a new service builds its projections from the stream's history.
            $this->redis()->xGroup('CREATE', $this->stream, $group, '0', true);
        } catch (\RedisException $e) {
            if (! str_contains($e->getMessage(), 'BUSYGROUP')) {
                throw $e;
            }
        }

        $this->redis()->clearLastError();
    }

    public function read(string $group, string $consumer, int $count, int $blockMs): array
    {
        $result = $this->redis()->xReadGroup($group, $consumer, [$this->stream => '>'], $count, $blockMs);

        return $this->decode($result[$this->stream] ?? []);
    }

    public function ack(string $group, string $messageId): void
    {
        $this->redis()->xAck($this->stream, $group, [$messageId]);
    }

    public function reclaim(string $group, string $consumer, int $minIdleMs, int $count): array
    {
        $pending = $this->redis()->xPending($this->stream, $group, '-', '+', $count) ?: [];
        $deliveries = [];

        foreach ($pending as [$id, , $idle, $times]) {
            if ($idle >= $minIdleMs) {
                $deliveries[$id] = (int) $times;
            }
        }

        if (! $deliveries) {
            return [];
        }

        $claimed = $this->redis()->xClaim($this->stream, $group, $consumer, $minIdleMs, array_keys($deliveries)) ?: [];

        $out = [];
        foreach ($this->decode($claimed) as $id => $envelope) {
            $out[$id] = ['envelope' => $envelope, 'deliveries' => $deliveries[$id] ?? 1];
        }

        return $out;
    }

    public function deadLetter(string $group, array $envelope, string $error): void
    {
        $this->redis()->xAdd($this->deadStream, '*', [
            'group' => $group,
            'type' => $envelope['type'] ?? '',
            'error' => mb_substr($error, 0, 2000),
            'envelope' => json_encode($envelope),
        ], 100000, true);
    }

    private function decode(array $messages): array
    {
        $out = [];

        foreach ($messages as $id => $fields) {
            $out[$id] = json_decode($fields['envelope'] ?? '{}', true) ?: [];
        }

        return $out;
    }
}
