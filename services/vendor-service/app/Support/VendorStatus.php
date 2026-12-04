<?php

namespace App\Support;

use App\Models\Vendor;
use App\Platform\Events\Events;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The only place a vendor's status changes. Records the change and publishes its event.
 */
class VendorStatus
{
    private const ALLOWED = [
        'approve' => [Vendor::PENDING],
        'reject' => [Vendor::PENDING],
        'suspend' => [Vendor::APPROVED],
        'reinstate' => [Vendor::SUSPENDED],
        'resubmit' => [Vendor::REJECTED],
    ];

    private const TARGET = [
        'approve' => Vendor::APPROVED,
        'reject' => Vendor::REJECTED,
        'suspend' => Vendor::SUSPENDED,
        'reinstate' => Vendor::APPROVED,
        'resubmit' => Vendor::PENDING,
    ];

    public function apply(Vendor $vendor, string $action, ?string $reason = null, ?int $actorId = null): Vendor
    {
        if (! in_array($vendor->status, self::ALLOWED[$action], true)) {
            throw new HttpException(409, "A {$vendor->status} vendor cannot be {$this->pastTense($action)}.");
        }

        return DB::transaction(function () use ($vendor, $action, $reason, $actorId) {
            $from = $vendor->status;
            $vendor->status = self::TARGET[$action];
            $vendor->status_reason = $reason;

            if ($action === 'approve') {
                $vendor->approved_at = now();
            }

            $vendor->save();
            $vendor->statusChanges()->create(['from' => $from, 'to' => $vendor->status, 'reason' => $reason, 'actor_id' => $actorId]);

            match ($action) {
                'approve' => Events::publish('vendor.approved', $vendor->eventData() + [
                    'payout_method' => $vendor->payout_method,
                    'payout_destination_masked' => $vendor->payoutDestinationMasked(),
                    'approved_at' => $vendor->approved_at->toIso8601ZuluString(),
                ]),
                'reject' => Events::publish('vendor.rejected', $vendor->eventData() + ['reason' => $reason]),
                'suspend' => Events::publish('vendor.suspended', $vendor->eventData() + ['reason' => $reason]),
                'reinstate' => Events::publish('vendor.reinstated', $vendor->eventData() + ['reason' => $reason]),
                'resubmit' => Events::publish('vendor.applied', $vendor->eventData()),
            };

            return $vendor;
        });
    }

    private function pastTense(string $action): string
    {
        return ['approve' => 'approved', 'reject' => 'rejected', 'suspend' => 'suspended', 'reinstate' => 'reinstated', 'resubmit' => 'resubmitted'][$action];
    }
}
