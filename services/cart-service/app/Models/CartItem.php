<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CartItem extends Model
{
    protected $fillable = ['cart_id', 'product_id', 'vendor_id', 'quantity', 'price_minor_at_add', 'currency'];

    protected function casts(): array
    {
        return ['product_id' => 'integer', 'vendor_id' => 'integer', 'quantity' => 'integer', 'price_minor_at_add' => 'integer'];
    }

    public function cart()
    {
        return $this->belongsTo(Cart::class);
    }
}
