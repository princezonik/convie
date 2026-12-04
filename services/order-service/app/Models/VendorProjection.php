<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorProjection extends Model
{
    protected $table = 'vendors';

    protected $primaryKey = 'vendor_id';

    public $incrementing = false;

    protected $fillable = ['vendor_id', 'owner_user_id', 'name'];
}
