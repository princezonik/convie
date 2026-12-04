<?php

namespace App\Http\Controllers;

use App\Models\Vendor;
use App\Support\VendorStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Internal API for admin, payout and payment services.
 */
class InternalVendorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,suspended']]);

        $vendors = Vendor::query()
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->oldest()
            ->paginate(50);

        $vendors->getCollection()->transform(fn (Vendor $v) => $v->toPrivateArray());

        return response()->json($vendors);
    }

    public function show(Vendor $vendor): JsonResponse
    {
        return response()->json(['data' => $vendor->toPrivateArray() + [
            'status_history' => $vendor->statusChanges()->orderBy('id')->get(),
        ]]);
    }

    public function transition(Request $request, Vendor $vendor, string $action, VendorStatus $status): JsonResponse
    {
        $needsReason = in_array($action, ['reject', 'suspend'], true);

        $data = $request->validate([
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'max:500'],
            'actor_id' => ['nullable', 'integer'],
        ]);

        $status->apply($vendor, $action, $data['reason'] ?? null, $data['actor_id'] ?? null);

        return response()->json(['data' => $vendor->refresh()->toPrivateArray()]);
    }

    /** Decrypted payout details. Never log this response. */
    public function payoutDestination(Vendor $vendor): JsonResponse
    {
        abort_unless($vendor->status === Vendor::APPROVED, 409, 'Vendor is not approved for payouts.');

        return response()->json(['data' => [
            'vendor_id' => $vendor->id,
            'country' => $vendor->country,
            'currency' => $vendor->currency,
            'method' => $vendor->payout_method,
            'bank_code' => $vendor->payout_bank_code,
            'account_number' => $vendor->payout_account_number,
            'account_name' => $vendor->payout_account_name,
            'provider' => $vendor->payout_provider,
            'business_name' => $vendor->business_name,
            'email' => $vendor->email,
        ]]);
    }
}
