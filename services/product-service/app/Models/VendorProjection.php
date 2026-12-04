<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Read-only copy of vendor-service data this service needs. */
class VendorProjection extends Model
{
    protected $table = 'vendors';

    protected $primaryKey = 'vendor_id';

    public $incrementing = false;

    protected $fillable = ['vendor_id', 'owner_user_id', 'name', 'slug', 'country', 'currency', 'status'];

    protected function casts(): array
    {
        return ['vendor_id' => 'integer', 'owner_user_id' => 'integer'];
    }
}
