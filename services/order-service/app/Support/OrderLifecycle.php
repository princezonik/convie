<?php

namespace App\Support;

use App\Models\Order;
use App\Models\SubOrder;
use App\Platform\Events\Events;
use Illuminate\Support\Facades\DB;

/**
 * Every order and sub-order state change, with the event it publishes.
 */
class OrderLifecycle
{
    public function markPaid(Order $order, array $payment): void
    {
        DB::transaction(function () use ($order, $payment) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if ($order->status !== Order::PENDING_PAYMENT) {
                if ($order->status === Order::CANCELLED) {
                    logger()->error('Payment succeeded for a cancelled order; it needs a manual refund.', ['order' => $order->number, 'reference' => $payment['reference'] ?? null]);
                }

                return;
            }

            if ((int) $payment['amount_minor'] !== $order->total_minor || $payment['currency'] !== $order->currency) {
                logger()->error('Payment amount does not match the order; not marking paid.', ['order' => $order->number]);

                return;
            }

            $order->update(['status' => Order::PAID, 'paid_at' => $payment['paid_at'] ?? now()]);
            $order->subOrders()->update(['status' => SubOrder::PAID]);
            $order->load('subOrders.items');

            Events::publish('order.paid', [
                'order_id' => $order->id,
                'number' => $order->number,
                'buyer_id' => $order->buyer_id,
                'currency' => $order->currency,
                'total_minor' => $order->total_minor,
                'payment_reference' => $order->payment_reference ?? ($payment['reference'] ?? null),
                'gateway' => $payment['gateway'] ?? $order->payment_gateway,
                'paid_at' => $order->paid_at->toIso8601ZuluString(),
                'sub_orders' => $order->subOrders->map(fn (SubOrder $s) => [
                    'sub_order_id' => $s->id,
                    'vendor_id' => $s->vendor_id,
                    'vendor_currency' => $s->vendor_currency,
                    'items' => $s->items->map(fn ($i) => [
                        'product_id' => $i->product_id, 'name' => $i->name, 'quantity' => $i->quantity, 'unit_price_minor' => $i->unit_price_minor,
                    ])->all(),
                    'subtotal_minor' => $s->subtotal_minor,
                    'shipping_minor' => $s->shipping_minor,
                    'commission_minor' => $s->commission_minor,
                    'vendor_net_minor' => $s->vendor_net_minor,
                    'charged_total_minor' => $s->charged_total_minor,
                    'fx_rate' => (string) $s->fx_rate,
                    'fx_spread' => (string) $s->fx_spread,
                ])->all(),
            ]);
        });
    }

    public function cancel(Order $order, string $reason): bool
    {
        return DB::transaction(function () use ($order, $reason) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();

            if ($order->status !== Order::PENDING_PAYMENT) {
                return false;
            }

            $order->update(['status' => Order::CANCELLED, 'cancel_reason' => $reason]);
            $order->subOrders()->update(['status' => SubOrder::CANCELLED]);

            // product-service returns the reserved stock when it sees this.
            Events::publish('order.cancelled', [
                'order_id' => $order->id,
                'number' => $order->number,
                'buyer_id' => $order->buyer_id,
                'reason' => $reason,
                'items' => $order->load('subOrders.items')->items(),
            ]);

            return true;
        });
    }

    public function ship(SubOrder $subOrder, string $carrier, string $tracking): void
    {
        abort_unless($subOrder->status === SubOrder::PAID, 409, 'Only paid orders can be marked shipped.');

        DB::transaction(function () use ($subOrder, $carrier, $tracking) {
            $subOrder->update(['status' => SubOrder::SHIPPED, 'carrier' => $carrier, 'tracking_number' => $tracking, 'shipped_at' => now()]);

            Events::publish('order.shipped', [
                'order_id' => $subOrder->order_id,
                'number' => $subOrder->order->number,
                'sub_order_id' => $subOrder->id,
                'buyer_id' => $subOrder->order->buyer_id,
                'vendor_id' => $subOrder->vendor_id,
                'carrier' => $carrier,
                'tracking_number' => $tracking,
            ]);
        });
    }

    public function deliver(SubOrder $subOrder, bool $auto = false): void
    {
        abort_unless($subOrder->status === SubOrder::SHIPPED, 409, 'Only shipped orders can be confirmed delivered.');

        DB::transaction(function () use ($subOrder, $auto) {
            $subOrder->update(['status' => SubOrder::DELIVERED, 'delivered_at' => now()]);

            Events::publish('order.delivered', [
                'order_id' => $subOrder->order_id,
                'number' => $subOrder->order->number,
                'sub_order_id' => $subOrder->id,
                'buyer_id' => $subOrder->order->buyer_id,
                'vendor_id' => $subOrder->vendor_id,
                'delivered_at' => $subOrder->delivered_at->toIso8601ZuluString(),
                'auto_confirmed' => $auto,
                'product_ids' => $subOrder->items()->pluck('product_id')->all(),
            ]);

            $this->completeIfDone($subOrder->order);
        });
    }

    public function markRefunded(SubOrder $subOrder, int $amountMinor): void
    {
        $subOrder->update(['status' => SubOrder::REFUNDED, 'refunded_minor' => $subOrder->refunded_minor + $amountMinor]);
        $this->completeIfDone($subOrder->order);
    }

    private function completeIfDone(Order $order): void
    {
        $open = $order->subOrders()->whereNotIn('status', [SubOrder::DELIVERED, SubOrder::REFUNDED])->exists();

        if (! $open && $order->status === Order::PAID) {
            $order->update(['status' => Order::COMPLETED]);
        }
    }
}
