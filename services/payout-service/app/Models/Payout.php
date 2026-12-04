<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payout extends Model
{
    public const IN_TRANSIT = 'in_transit';
    public const PAID = 'paid';
    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'vendor_id' => 'integer', 'paid_at' => 'datetime'];
    }
}
