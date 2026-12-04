<?php

namespace App\Events;

use App\Support\Stock;

/** order.cancelled → return the reserved stock. */
class ReleaseCancelledOrderStock
{
    public function __construct(private readonly Stock $stock) {}

    public function handle(array $data): void
    {
        $this->stock->release($data['number']);
    }
}
