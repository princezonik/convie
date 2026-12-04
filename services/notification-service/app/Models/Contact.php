<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Contact extends Model
{
    protected $guarded = ['id'];

    public static function user(int $userId): ?self
    {
        return static::where('kind', 'user')->where('ref_id', $userId)->first();
    }

    public static function vendor(int $vendorId): ?self
    {
        return static::where('kind', 'vendor')->where('ref_id', $vendorId)->first();
    }
}
