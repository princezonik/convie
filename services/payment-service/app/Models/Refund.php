<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    protected $table = 'refunds';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'vendor_amount_minor' => 'integer', 'commission_reversed_minor' => 'integer'];
    }

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
