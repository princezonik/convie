<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Vendor extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    public const SUSPENDED = 'suspended';

    protected $guarded = ['id', 'status', 'status_reason', 'approved_at', 'owner_user_id', 'slug'];

    protected $hidden = ['kyc_id_number', 'payout_account_number'];

    protected function casts(): array
    {
        return [
            'owner_user_id' => 'integer',
            'kyc_id_number' => 'encrypted',
            'payout_account_number' => 'encrypted',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Vendor $vendor) {
            $base = Str::slug($vendor->business_name) ?: 'vendor';
            $slug = $base;
            while (static::where('slug', $slug)->exists()) {
                $slug = $base.'-'.Str::lower(Str::random(4));
            }
            $vendor->slug = $slug;
        });

        static::saving(function (Vendor $vendor) {
            if ($vendor->isDirty('payout_account_number')) {
                $vendor->payout_account_last4 = substr((string) $vendor->payout_account_number, -4);
            }
        });
    }

    public function statusChanges()
    {
        return $this->hasMany(VendorStatusChange::class);
    }

    public function payoutDestinationMasked(): string
    {
        $label = $this->payout_method === 'bank'
            ? ($this->payout_bank_name ?: $this->payout_bank_code)
            : strtoupper((string) $this->payout_provider);

        return trim($label.' ••••'.$this->payout_account_last4);
    }

    public function kycMasked(): string
    {
        $number = (string) $this->kyc_id_number;

        return strtoupper($this->kyc_id_type).' ••••'.substr($number, -3);
    }

    /** What the owner and admins see: sensitive numbers masked. */
    public function toPrivateArray(): array
    {
        return array_merge($this->toArray(), [
            'kyc' => $this->kycMasked(),
            'payout_destination' => $this->payoutDestinationMasked(),
        ]);
    }

    /** What any visitor can see on a store page. */
    public function toPublicArray(): array
    {
        return $this->only(['id', 'business_name', 'slug', 'country', 'currency', 'description', 'approved_at']);
    }

    /** The shared contact block carried in vendor events. */
    public function eventData(): array
    {
        return [
            'vendor_id' => $this->id,
            'owner_user_id' => $this->owner_user_id,
            'business_name' => $this->business_name,
            'slug' => $this->slug,
            'country' => $this->country,
            'currency' => $this->currency,
            'email' => $this->email,
            'phone' => $this->phone,
        ];
    }
}
