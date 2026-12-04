<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\ReviewEligibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $productId = $request->validate(['product_id' => ['required', 'integer']])['product_id'];
        $published = Review::where('product_id', $productId)->where('status', 'published');

        $distribution = (clone $published)->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $count = (int) $distribution->sum();

        $page = (clone $published)->latest('id')->paginate(20);
        $page->getCollection()->transform(fn (Review $r) => $r->toApi());

        return response()->json(array_merge($page->toArray(), ['summary' => [
            'average' => $count ? round((clone $published)->avg('rating'), 1) : null,
            'count' => $count,
            'distribution' => collect(range(5, 1))->mapWithKeys(fn ($r) => [$r => (int) ($distribution[$r] ?? 0)]),
        ]]));
    }

    public function eligible(Request $request): JsonResponse
    {
        return response()->json(['data' => ReviewEligibility::where('buyer_id', $request->user()->id)
            ->whereNull('reviewed_at')->latest('id')->get(['product_id', 'sub_order_id', 'created_at'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'title' => ['nullable', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:3000'],
        ]);

        $user = $request->user();

        $review = DB::transaction(function () use ($data, $user) {
            $eligibility = ReviewEligibility::where('buyer_id', $user->id)->where('product_id', $data['product_id'])
                ->orderByRaw('reviewed_at is not null')->oldest('id')->lockForUpdate()->first();

            abort_unless($eligibility, 403, 'You can review a product once it has been delivered to you.');
            abort_if($eligibility->reviewed_at, 409, 'You have already reviewed this purchase.');

            $eligibility->update(['reviewed_at' => now()]);

            return Review::create($data + ['buyer_id' => $user->id, 'buyer_name' => $user->name, 'sub_order_id' => $eligibility->sub_order_id]);
        });

        return response()->json(['message' => 'Thanks for your review.', 'data' => $review->toApi()], 201);
    }

    public function hide(Request $request, int $id): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:250']])['reason'];
        $review = Review::findOrFail($id);
        $review->update(['status' => 'hidden', 'hidden_reason' => $reason]);

        return response()->json(['data' => $review->only(['id', 'status', 'hidden_reason'])]);
    }
}
