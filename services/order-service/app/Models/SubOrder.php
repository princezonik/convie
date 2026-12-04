<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubOrder extends Model
{
    public const PENDING_PAYMENT = 'pending_payment';
    public const PAID = 'paid';
    public const SHIPPED = 'shipped';
    public const DELIVERED = 'delivered';
    public const REFUNDED = 'refunded';
    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'vendor_id' => 'integer',
            'subtotal_minor' => 'integer',
            'shipping_minor' => 'integer',
            'commission_minor' => 'integer',
            'vendor_net_minor' => 'integer',
            'charged_total_minor' => 'integer',
            'refunded_minor' => 'integer',
            'fx_rate' => 'decimal:10',
            'fx_spread' => 'decimal:4',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function vendor()
    {
        return $this->belongsTo(VendorProjection::class, 'vendor_id', 'vendor_id');
    }

    public function toApi(bool $forVendor = false): array
    {
        $data = [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->vendor_name,
            'status' => $this->status,
            'charged_total_minor' => $this->charged_total_minor,
            'carrier' => $this->carrier,
            'tracking_number' => $this->tracking_number,
            'shipped_at' => $this->shipped_at?->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
            'items' => $this->items->map->toApi()->all(),
        ];

        if ($forVendor) {
            $data += [
                'order_number' => $this->order->number,
                'vendor_currency' => $this->vendor_currency,
                'subtotal_minor' => $this->subtotal_minor,
                'shipping_minor' => $this->shipping_minor,
                'commission_minor' => $this->commission_minor,
                'vendor_net_minor' => $this->vendor_net_minor,
                'shipping_address' => $this->order->shipping_address,
                'created_at' => $this->created_at?->toIso8601ZuluString(),
            ];
        }

        return $data;
    }
}
