<?php

namespace App\Events;

use App\Support\Postings;

/** order.delivered → funds release after the hold period. */
class StartHold
{
    public function __construct(private readonly Postings $postings) {}

    public function handle(array $data): void
    {
        $this->postings->scheduleRelease($data);
    }
}
