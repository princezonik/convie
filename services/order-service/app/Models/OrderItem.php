<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'quantity' => 'integer',
            'unit_price_minor' => 'integer',
            'charged_unit_price_minor' => 'integer',
            'commission_minor' => 'integer',
        ];
    }

    public function toApi(): array
    {
        return $this->only(['product_id', 'name', 'image', 'quantity', 'unit_price_minor', 'charged_unit_price_minor']);
    }
}
