<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    public const PENDING_PAYMENT = 'pending_payment';
    public const PAID = 'paid';
    public const COMPLETED = 'completed';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'buyer_id' => 'integer',
            'subtotal_minor' => 'integer',
            'shipping_minor' => 'integer',
            'total_minor' => 'integer',
            'shipping_address' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public static function newNumber(): string
    {
        do {
            // No 0/O or 1/I so numbers read cleanly over the phone.
            $number = 'CNV-'.substr(str_shuffle(str_repeat('ABCDEFGHJKLMNPQRSTUVWXYZ23456789', 3)), 0, 6);
        } while (static::where('number', $number)->exists());

        return $number;
    }

    public function subOrders()
    {
        return $this->hasMany(SubOrder::class)->orderBy('id');
    }

    public function items(): array
    {
        return $this->subOrders->flatMap->items->map(fn (OrderItem $i) => ['product_id' => $i->product_id, 'quantity' => $i->quantity])->values()->all();
    }

    public function toApi(): array
    {
        $this->loadMissing('subOrders.items');

        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'cancel_reason' => $this->cancel_reason,
            'currency' => $this->currency,
            'subtotal_minor' => $this->subtotal_minor,
            'shipping_minor' => $this->shipping_minor,
            'total_minor' => $this->total_minor,
            'payment_reference' => $this->payment_reference,
            'shipping_address' => $this->shipping_address,
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'paid_at' => $this->paid_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'sub_orders' => $this->subOrders->map->toApi()->all(),
        ];
    }
}
