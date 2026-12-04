<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorProjection extends Model
{
    protected $table = 'vendors';

    protected $primaryKey = 'vendor_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'suspended' => 'boolean', 'held' => 'boolean', 'owner_user_id' => 'integer'];
    }

    public function canBePaid(): bool
    {
        return ! $this->suspended && ! $this->held;
    }

    public function isNew(): bool
    {
        return ! $this->approved_at || $this->approved_at->gt(now()->subDays(config('payouts.new_vendor_period_days')));
    }
}
