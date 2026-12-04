<?php

namespace App\Http\Controllers;

use App\Models\VendorProjection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Manual payout holds for admin (BR-12). */
class InternalPayoutController extends Controller
{
    public function hold(Request $request, int $vendorId): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'];
        $vendor = VendorProjection::findOrFail($vendorId);
        $vendor->update(['held' => true, 'hold_reason' => $reason]);

        return response()->json(['data' => $vendor]);
    }

    public function release(int $vendorId): JsonResponse
    {
        $vendor = VendorProjection::findOrFail($vendorId);
        $vendor->update(['held' => false, 'hold_reason' => null]);

        return response()->json(['data' => $vendor]);
    }
}
