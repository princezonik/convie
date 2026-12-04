<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transfer extends Model
{
    protected $table = 'transfers';

    protected $guarded = ['id'];

    public const PENDING = 'pending';
    public const SUCCEEDED = 'succeeded';
    public const FAILED = 'failed';

    protected function casts(): array
    {
        return ['payout_id' => 'integer', 'vendor_id' => 'integer', 'amount_minor' => 'integer'];
    }
}
