<?php

namespace App\Events;

use App\Support\Postings;

/** order.paid → capture entries per sub-order. */
class RecordCapture
{
    public function __construct(private readonly Postings $postings) {}

    public function handle(array $data): void
    {
        foreach ($data['sub_orders'] as $sub) {
            $this->postings->orderPaid($data, $sub);
        }
    }
}
