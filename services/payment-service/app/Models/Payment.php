<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $table = 'payments';

    protected $guarded = ['id'];

    public const PENDING = 'pending';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';

    protected $hidden = ['fake_outcome'];

    protected function casts(): array
    {
        return ['order_id' => 'integer', 'buyer_id' => 'integer', 'amount_minor' => 'integer', 'refunded_minor' => 'integer', 'paid_at' => 'datetime'];
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class);
    }

    public function toApi(): array
    {
        return $this->only(['reference', 'order_id', 'order_number', 'amount_minor', 'currency', 'gateway', 'status', 'refunded_minor', 'failure_reason', 'authorization_url'])
            + ['paid_at' => $this->paid_at?->toIso8601ZuluString()];
    }
}
