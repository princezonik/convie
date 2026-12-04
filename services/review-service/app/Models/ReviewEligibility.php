<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReviewEligibility extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'product_id' => 'integer'];
    }
}
