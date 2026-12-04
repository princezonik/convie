<?php

namespace App\Events;

use App\Models\Contact;
use App\Support\Notifier;

/**
 * Every event that results in a message. The matrix is in docs/specs/notifications.md.
 */
class Notify
{
    public function __construct(private readonly Notifier $notifier) {}

    public function handle(array $d, array $envelope): void
    {
        $id = $envelope['id'];

        match ($envelope['type']) {
            'user.registered' => $this->userRegistered($d, $id),
            'vendor.applied' => $this->vendorApplied($d, $id),
            'vendor.approved' => $this->toVendor('vendor_approved', $this->saveVendor($d), $d, $id),
            'vendor.rejected' => $this->toVendor('vendor_rejected', $this->saveVendor($d), $d, $id),
            'vendor.suspended' => $this->toVendor('vendor_suspended', $this->saveVendor($d), $d, $id),
            'vendor.reinstated' => $this->toVendor('vendor_reinstated', $this->saveVendor($d), $d, $id),
            'product.moderated' => $this->toVendor('product_moderated', Contact::vendor($d['vendor_id']), $d, $id),
            'order.paid' => $this->orderPaid($d, $id),
            'order.cancelled' => in_array($d['reason'], ['expired', 'payment_failed'], true)
                ? $this->toBuyer('order_cancelled', $d['buyer_id'], $d, $id) : null,
            'order.shipped' => $this->toBuyer('order_shipped', $d['buyer_id'], $d, $id),
            'order.delivered' => $this->toVendor('order_delivered', Contact::vendor($d['vendor_id']), $d, $id),
            'payment.refunded' => $this->toBuyer('refund_issued', $d['buyer_id'], $d + ['number' => $d['order_number'] ?? '#'.$d['order_id']], $id),
            'payout.paid' => $this->toVendor('payout_paid', Contact::vendor($d['vendor_id']), $d, $id),
            'payout.failed' => $this->payoutFailed($d, $id),
            default => null,
        };
    }

    private function userRegistered(array $d, string $id): void
    {
        Contact::updateOrCreate(['kind' => 'user', 'ref_id' => $d['user_id']], ['owner_user_id' => $d['user_id'], 'name' => $d['name'], 'email' => $d['email']]);

        $this->notifier->send('welcome', ['user_id' => $d['user_id'], 'email' => $d['email']], $d, $id);
    }

    private function vendorApplied(array $d, string $id): void
    {
        $contact = $this->saveVendor($d);
        $this->toVendor('vendor_application_received', $contact, $d, $id);
        $this->notifier->send('vendor_application_ops', ['email' => config('notifications.ops_email')], $d, $id);
    }

    private function orderPaid(array $d, string $id): void
    {
        $this->toBuyer('order_receipt', $d['buyer_id'], $d, $id);

        foreach ($d['sub_orders'] as $sub) {
            $this->toVendor('vendor_new_order', Contact::vendor($sub['vendor_id']), ['number' => $d['number'], 'sub' => $sub], $id);
        }
    }

    private function payoutFailed(array $d, string $id): void
    {
        $this->toVendor('payout_failed', Contact::vendor($d['vendor_id']), $d, $id);
        $this->notifier->send('payout_failed', ['email' => config('notifications.ops_email')], $d, $id);
    }

    private function saveVendor(array $d): Contact
    {
        $contact = Contact::firstOrNew(['kind' => 'vendor', 'ref_id' => $d['vendor_id']]);
        $contact->fill(array_filter([
            'owner_user_id' => $d['owner_user_id'] ?? null,
            'name' => $d['business_name'] ?? null,
            'email' => $d['email'] ?? null,
            'phone' => $d['phone'] ?? null,
        ], fn ($v) => $v !== null))->save();

        return $contact;
    }

    private function toBuyer(string $template, int $userId, array $data, string $id): void
    {
        $contact = Contact::user($userId);

        if (! $contact) {
            logger()->warning("No contact for user {$userId}; {$template} sent in-app only.");
        }

        $this->notifier->send($template, ['user_id' => $userId, 'email' => $contact?->email], $data, $id);
    }

    private function toVendor(string $template, ?Contact $contact, array $data, string $id): void
    {
        if (! $contact) {
            logger()->warning("No contact for vendor; {$template} not sent.", $data);

            return;
        }

        $this->notifier->send($template, ['user_id' => $contact->owner_user_id, 'email' => $contact->email, 'phone' => $contact->phone],
            $data + ['business_name' => $contact->name], $id);
    }
}
