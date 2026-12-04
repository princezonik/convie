<?php

namespace App\Http\Controllers;

use App\Http\Requests\VendorRequest;
use App\Models\Vendor;
use App\Platform\Events\Events;
use App\Support\VendorRules;
use App\Support\VendorStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VendorController extends Controller
{
    /** Apply to sell. One vendor per user; needs a verified email. */
    public function store(VendorRequest $request): JsonResponse
    {
        $user = $request->user();

        abort_unless($user->emailVerified, 403, 'Verify your email address before applying to sell.');
        abort_if(Vendor::where('owner_user_id', $user->id)->exists(), 409, 'You already have a vendor account.');

        $vendor = DB::transaction(function () use ($request, $user) {
            $vendor = new Vendor($request->validated());
            $vendor->owner_user_id = $user->id;
            $vendor->currency = VendorRules::CURRENCY[$vendor->country];
            $vendor->status = Vendor::PENDING;
            $vendor->save();

            $vendor->statusChanges()->create(['from' => null, 'to' => Vendor::PENDING, 'actor_id' => $user->id]);
            Events::publish('vendor.applied', $vendor->eventData());

            return $vendor;
        });

        return response()->json(['message' => 'Application received. We will review it within 48 hours.', 'data' => $vendor->toPrivateArray()], 201);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->own($request)->toPrivateArray()]);
    }

    /**
     * Pending or rejected: any field (a rejected application goes back to review).
     * Approved or suspended: contact details and description only.
     */
    public function update(VendorRequest $request, VendorStatus $status): JsonResponse
    {
        $vendor = $this->own($request);
        $data = $request->validated();

        if (in_array($vendor->status, [Vendor::APPROVED, Vendor::SUSPENDED], true)) {
            $locked = array_diff(array_keys($data), ['email', 'phone', 'address', 'description']);
            abort_if($locked, 422, 'An approved vendor can only change contact details and description. Contact support to change: '.implode(', ', $locked).'.');
        }

        DB::transaction(function () use ($vendor, $data, $status) {
            $vendor->fill($data);
            if (isset($data['country'])) {
                $vendor->currency = VendorRules::CURRENCY[$data['country']];
            }
            $vendor->save();

            if ($vendor->status === Vendor::REJECTED) {
                $status->apply($vendor, 'resubmit', 'Resubmitted by vendor', $vendor->owner_user_id);
            }
        });

        return response()->json(['message' => 'Vendor details updated.', 'data' => $vendor->refresh()->toPrivateArray()]);
    }

    /** Public store profile. */
    public function show(string $slug): JsonResponse
    {
        $vendor = Vendor::where('slug', $slug)->where('status', Vendor::APPROVED)->firstOrFail();

        return response()->json(['data' => $vendor->toPublicArray()]);
    }

    private function own(Request $request): Vendor
    {
        $vendor = Vendor::where('owner_user_id', $request->user()->id)->first();
        abort_unless($vendor, 404, 'You do not have a vendor account yet.');
        $request->attributes->set('vendor', $vendor);

        return $vendor;
    }
}
