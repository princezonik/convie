<?php

namespace App\Support;

use App\Models\Order;
use App\Platform\Auth\AuthUser;
use App\Platform\Events\Events;
use App\Platform\Http\Internal;
use App\Platform\Http\ServiceUnavailable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Turns the buyer's cart into one order with a sub-order per vendor, holds the
 * stock and starts the payment. See docs/specs/services/order.md.
 */
class Checkout
{
    public function __construct(private readonly Pricing $pricing) {}

    public function place(AuthUser $buyer, array $address): array
    {
        $currency = $this->pricing->buyerCurrency($address['country']);
        abort_unless($currency, 422, 'We do not ship to that country yet.');

        $cart = Internal::call('cart', fn ($http) => $http->get("/api/internal/cart/{$buyer->id}"))->json('data');
        abort_if(($cart['item_count'] ?? 0) === 0, 422, 'Your cart is empty.');

        $blocking = collect($cart['vendors'])->flatMap(fn ($v) => $v['items'])
            ->filter(fn ($line) => array_diff($line['issues'], ['price_changed']) !== [])->values();

        if ($blocking->isNotEmpty()) {
            throw new HttpException(409, 'Some items in your cart are unavailable or short of stock. Update your cart and try again.');
        }

        $number = Order::newNumber();
        $plan = $this->plan($cart, $currency);

        $reserve = Internal::call('product', fn ($http) => $http->post('/api/internal/products/reserve', [
            'reservation_key' => $number,
            'items' => collect($plan['sub_orders'])->flatMap(fn ($s) => $s['items'])
                ->map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => $i['quantity']])->values()->all(),
        ]), [409]);

        if ($reserve->status() === 409) {
            throw new HttpException(409, 'Some items sold out while you were checking out. Update your cart and try again.');
        }

        $order = DB::transaction(fn () => $this->save($number, $buyer, $address, $currency, $plan));

        try {
            $payment = Internal::call('payment', fn ($http) => $http->post('/api/internal/payments', [
                'order_id' => $order->id,
                'order_number' => $order->number,
                'buyer_id' => $buyer->id,
                'email' => $buyer->email,
                'country' => $order->country,
                'amount_minor' => $order->total_minor,
                'currency' => $order->currency,
                'callback_url' => rtrim(config('platform.frontend_url'), '/').'/checkout/return?order='.$order->id,
            ]))->json('data');
        } catch (ServiceUnavailable $e) {
            app(OrderLifecycle::class)->cancel($order, 'payment_unavailable');
            throw $e;
        }

        $order->update(['payment_reference' => $payment['reference'], 'payment_gateway' => $payment['gateway']]);

        return ['order' => $order->toApi(), 'payment' => $payment];
    }

    /** Prices every line in the vendor's currency and the buyer's. */
    private function plan(array $cart, string $currency): array
    {
        $subOrders = [];

        foreach ($cart['vendors'] as $group) {
            $quote = $this->pricing->quote($group['currency'], $currency);
            $items = [];
            $subtotal = $commission = $chargedGoods = 0;

            foreach ($group['items'] as $line) {
                $lineSubtotal = $line['price_minor'] * $line['quantity'];
                $lineCommission = $this->pricing->commission($lineSubtotal, $line['category'] ?? null);
                $chargedUnit = $this->pricing->convert($line['price_minor'], $quote['rate']);

                $items[] = [
                    'product_id' => $line['product_id'],
                    'name' => $line['name'],
                    'category' => $line['category'] ?? null,
                    'image' => $line['image'] ?? null,
                    'quantity' => $line['quantity'],
                    'unit_price_minor' => $line['price_minor'],
                    'charged_unit_price_minor' => $chargedUnit,
                    'commission_minor' => $lineCommission,
                ];

                $subtotal += $lineSubtotal;
                $commission += $lineCommission;
                $chargedGoods += $chargedUnit * $line['quantity'];
            }

            $shipping = $this->pricing->shipping($group['currency']);
            $chargedShipping = $this->pricing->convert($shipping, $quote['rate']);

            $subOrders[] = [
                'vendor_id' => $group['vendor_id'],
                'vendor_name' => $group['vendor_name'] ?? null,
                'vendor_currency' => $group['currency'],
                'subtotal_minor' => $subtotal,
                'shipping_minor' => $shipping,
                'commission_minor' => $commission,
                'vendor_net_minor' => $subtotal + $shipping - $commission,
                'charged_goods_minor' => $chargedGoods,
                'charged_shipping_minor' => $chargedShipping,
                'charged_total_minor' => $chargedGoods + $chargedShipping,
                'fx_rate' => $quote['rate'],
                'fx_spread' => $quote['spread'],
                'items' => $items,
            ];
        }

        return [
            'sub_orders' => $subOrders,
            'subtotal_minor' => array_sum(array_column($subOrders, 'charged_goods_minor')),
            'shipping_minor' => array_sum(array_column($subOrders, 'charged_shipping_minor')),
        ];
    }

    private function save(string $number, AuthUser $buyer, array $address, string $currency, array $plan): Order
    {
        $order = Order::create([
            'number' => $number,
            'status' => Order::PENDING_PAYMENT,
            'buyer_id' => $buyer->id,
            'buyer_email' => $buyer->email,
            'country' => $address['country'],
            'currency' => $currency,
            'subtotal_minor' => $plan['subtotal_minor'],
            'shipping_minor' => $plan['shipping_minor'],
            'total_minor' => $plan['subtotal_minor'] + $plan['shipping_minor'],
            'shipping_address' => $address,
            'expires_at' => now()->addMinutes(config('checkout.payment_window_minutes')),
        ]);

        foreach ($plan['sub_orders'] as $s) {
            $subOrder = $order->subOrders()->create(['status' => \App\Models\SubOrder::PENDING_PAYMENT] + collect($s)->only([
                'vendor_id', 'vendor_name', 'vendor_currency', 'subtotal_minor', 'shipping_minor', 'commission_minor',
                'vendor_net_minor', 'charged_total_minor', 'fx_rate', 'fx_spread',
            ])->all());

            $subOrder->items()->createMany($s['items']);
        }

        return $order;
    }
}
