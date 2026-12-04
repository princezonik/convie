<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockReservation extends Model
{
    protected $fillable = ['reservation_key', 'product_id', 'quantity', 'status'];
}
