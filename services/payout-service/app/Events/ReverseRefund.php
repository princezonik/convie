<?php

namespace App\Events;

use App\Support\Postings;

/** payment.refunded → reverse the vendor's share and Convie's commission. */
class ReverseRefund
{
    public function __construct(private readonly Postings $postings) {}

    public function handle(array $data): void
    {
        $this->postings->refund($data);
    }
}
