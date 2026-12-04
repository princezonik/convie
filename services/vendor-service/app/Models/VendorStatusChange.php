<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorStatusChange extends Model
{
    public $timestamps = false;

    protected $fillable = ['vendor_id', 'from', 'to', 'reason', 'actor_id'];
}
