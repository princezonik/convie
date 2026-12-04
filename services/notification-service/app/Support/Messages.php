<?php

namespace App\Support;

use App\Platform\Support\Money;

/**
 * The words of every message. Channels per template follow docs/specs/notifications.md.
 */
class Messages
{
    public const CHANNELS = [
        'verify_email' => ['email'],
        'password_reset' => ['email'],
        'welcome' => ['email', 'in_app'],
        'vendor_application_received' => ['email', 'in_app'],
        'vendor_application_ops' => ['email'],
        'vendor_approved' => ['email', 'sms', 'in_app'],
        'vendor_rejected' => ['email', 'in_app'],
        'vendor_suspended' => ['email', 'sms', 'in_app'],
        'vendor_reinstated' => ['email', 'in_app'],
        'product_moderated' => ['email', 'in_app'],
        'order_receipt' => ['email', 'in_app'],
        'vendor_new_order' => ['email', 'sms', 'in_app'],
        'order_cancelled' => ['email', 'in_app'],
        'order_shipped' => ['email', 'in_app'],
        'order_delivered' => ['in_app'],
        'refund_issued' => ['email', 'in_app'],
        'payout_paid' => ['email', 'sms', 'in_app'],
        'payout_failed' => ['email', 'in_app'],
    ];

    /** @return array{subject: string, lines: string[], action: ?array, code: ?string, sms: ?string, link: ?string} */
    public static function build(string $template, array $d): array
    {
        $url = fn (string $path) => rtrim(config('platform.frontend_url'), '/').$path;
        $money = fn (int $minor, string $cur) => Money::format($minor, $cur);
        $m = fn (string $subject, array $lines, ?array $action = null, ?string $sms = null, ?string $code = null) => [
            'subject' => $subject, 'lines' => $lines, 'action' => $action, 'sms' => $sms, 'code' => $code, 'link' => $action['url'] ?? null,
        ];

        return match ($template) {
            'verify_email' => $m('Your Convie verification code', [
                "Enter this code to verify your email address. It expires in {$d['expires_minutes']} minutes.",
                'If you did not create a Convie account, you can ignore this email.',
            ], null, null, $d['code']),

            'password_reset' => $m('Reset your Convie password', [
                "Someone asked to reset the password for this account. The link works for {$d['expires_minutes']} minutes.",
                'If it was not you, ignore this email and your password stays the same.',
            ], ['label' => 'Choose a new password', 'url' => $d['reset_url']]),

            'welcome' => $m("Welcome to Convie, {$d['name']}", [
                'You can now buy from independent vendors across Nigeria, Ghana and Kenya and pay in your own currency.',
                'Run a business? Apply to sell from your account page.',
            ], ['label' => 'Start shopping', 'url' => $url('/')]),

            'vendor_application_received' => $m('We received your vendor application', [
                "Thanks for applying to sell as {$d['business_name']}.",
                'Our team checks your details and ID, usually within 48 hours. We will email you when there is a decision.',
            ], ['label' => 'View your application', 'url' => $url('/vendor')]),

            'vendor_application_ops' => $m("New vendor application: {$d['business_name']}", [
                "Country: {$d['country']} · Settlement currency: {$d['currency']}",
                "Contact: {$d['email']} · {$d['phone']}",
            ], ['label' => 'Review applications', 'url' => $url('/admin/vendors')]),

            'vendor_approved' => $m("{$d['business_name']} is approved to sell on Convie", [
                'Your vendor account is live. Add your products to start selling.',
                'Your first 10 listings are checked by our team before they go live; after that they publish straight away.',
                'Payouts go to '.($d['payout_destination_masked'] ?? 'your payout account').' every Monday.',
            ], ['label' => 'Add your first product', 'url' => $url('/vendor/products/new')],
                "Convie: {$d['business_name']} is approved. Add your products at ".$url('/vendor')),

            'vendor_rejected' => $m('Your vendor application needs changes', [
                "We could not approve {$d['business_name']} yet.",
                'Reason: '.($d['reason'] ?? 'not given'),
                'Update your application and it goes back for review.',
            ], ['label' => 'Update your application', 'url' => $url('/vendor')]),

            'vendor_suspended' => $m("{$d['business_name']} has been suspended", [
                'Your listings are hidden and payouts are paused.',
                'Reason: '.($d['reason'] ?? 'not given'),
                'Reply to this email if you think this is a mistake.',
            ], null, "Convie: {$d['business_name']} is suspended and listings are hidden. Check your email for details."),

            'vendor_reinstated' => $m("{$d['business_name']} is active again", [
                'Your listings are visible again and payouts resume on the next run.',
            ], ['label' => 'Go to your dashboard', 'url' => $url('/vendor')]),

            'product_moderated' => $d['status'] === 'active'
                ? $m("“{$d['name']}” is live", ['Your product passed review and buyers can now see it.'], ['label' => 'View your products', 'url' => $url('/vendor/products')])
                : $m("“{$d['name']}” was not approved", ['Reason: '.($d['reason'] ?? 'not given'), 'Edit the product and it goes back for review.'], ['label' => 'Edit the product', 'url' => $url("/vendor/products/{$d['product_id']}/edit")]),

            'order_receipt' => $m("Order {$d['number']} is confirmed", array_merge(
                ['Thanks for your order. We have told the '.(count($d['sub_orders']) === 1 ? 'vendor' : count($d['sub_orders']).' vendors').' and they will ship to you directly.'],
                array_map(fn ($s) => collect($s['items'])->map(fn ($i) => "{$i['quantity']} × {$i['name']}")->implode(', '), $d['sub_orders']),
                ['Total paid: '.$money($d['total_minor'], $d['currency'])],
            ), ['label' => 'Track your order', 'url' => $url("/orders/{$d['order_id']}")]),

            'vendor_new_order' => $m("New order {$d['number']}", [
                collect($d['sub']['items'])->map(fn ($i) => "{$i['quantity']} × {$i['name']}")->implode(', '),
                'You will receive '.$money($d['sub']['vendor_net_minor'], $d['sub']['vendor_currency']).' after delivery and the hold period.',
                'Ship it and add the tracking number so the buyer can follow it.',
            ], ['label' => 'Open the order', 'url' => $url("/vendor/orders/{$d['sub']['sub_order_id']}")],
                "Convie: new order {$d['number']}, you earn ".$money($d['sub']['vendor_net_minor'], $d['sub']['vendor_currency']).'. Ship it from your dashboard.'),

            'order_cancelled' => $m("Order {$d['number']} was cancelled", [
                $d['reason'] === 'expired' ? 'We did not receive payment in time, so the order was cancelled and nothing was charged.' : 'The payment did not go through, so the order was cancelled.',
                'The items are back in stock if you would like to try again.',
            ], ['label' => 'Go to your cart', 'url' => $url('/cart')]),

            'order_shipped' => $m("Your order {$d['number']} is on its way", [
                "Shipped with {$d['carrier']}. Tracking number: {$d['tracking_number']}.",
                'When it arrives, confirm delivery on the order page.',
            ], ['label' => 'View the order', 'url' => $url("/orders/{$d['order_id']}")]),

            'order_delivered' => $m("Order {$d['number']} was delivered", [
                $d['auto_confirmed'] ? 'Delivery was confirmed automatically.' : 'The buyer confirmed delivery.',
                'Your earnings move to available after the hold period.',
            ], ['label' => 'View payouts', 'url' => $url('/vendor/payouts')]),

            'refund_issued' => $m('Your refund is on its way', [
                $money($d['amount_minor'], $d['currency'])." is being returned to your original payment method for order {$d['number']}.",
                'Banks usually take 5 to 10 working days to show it.',
            ], ['label' => 'View the order', 'url' => $url("/orders/{$d['order_id']}")]),

            'payout_paid' => $m('You have been paid '.$money($d['amount_minor'], $d['currency']), [
                'The money is on its way to your payout account. Reference: '.($d['reference'] ?? '—'),
            ], ['label' => 'View payouts', 'url' => $url('/vendor/payouts')],
                'Convie: payout of '.$money($d['amount_minor'], $d['currency']).' sent. Ref '.($d['reference'] ?? '')),

            'payout_failed' => $m('A payout of '.$money($d['amount_minor'], $d['currency']).' did not go through', [
                'Reason: '.($d['reason'] ?? 'not given'),
                'The money is back in your available balance. Check your payout details; we will try again on the next run.',
            ], ['label' => 'Check payout details', 'url' => $url('/vendor')]),

            default => throw new \InvalidArgumentException("Unknown template {$template}"),
        };
    }
}
