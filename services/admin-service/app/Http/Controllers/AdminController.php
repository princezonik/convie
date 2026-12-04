<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Platform\Http\Internal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Back office. Holds no domain data: each action is done by the owning service
 * through its internal API, and recorded here with who did it and why.
 */
class AdminController extends Controller
{
    // Reads

    public function vendors(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,suspended']])['status'] ?? null;

        return $this->read('vendor', fn ($http) => $http->get('/api/internal/vendors', array_filter(['status' => $status])));
    }

    public function vendor(int $id): JsonResponse
    {
        return $this->read('vendor', fn ($http) => $http->get("/api/internal/vendors/{$id}"));
    }

    public function products(Request $request): JsonResponse
    {
        $status = $request->validate(['status' => ['nullable', 'in:pending_review,active,rejected']])['status'] ?? 'pending_review';

        return $this->read('product', fn ($http) => $http->get('/api/internal/products', ['status' => $status]));
    }

    public function order(string $id): JsonResponse
    {
        return $this->read('order', fn ($http) => $http->get('/api/internal/orders/'.rawurlencode($id)));
    }

    public function auditLog(Request $request): JsonResponse
    {
        $filters = $request->validate(['target_type' => ['nullable', 'string'], 'target_id' => ['nullable', 'string'], 'actor_id' => ['nullable', 'integer']]);

        return response()->json(AuditLog::query()
            ->when($filters['target_type'] ?? null, fn ($q, $v) => $q->where('target_type', $v))
            ->when($filters['target_id'] ?? null, fn ($q, $v) => $q->where('target_id', $v))
            ->when($filters['actor_id'] ?? null, fn ($q, $v) => $q->where('actor_id', $v))
            ->latest('id')->paginate(50));
    }

    // Actions

    public function vendorAction(Request $request, int $id, string $action): JsonResponse
    {
        $reason = $this->reason($request, in_array($action, ['reject', 'suspend'], true));

        return $this->act($request, "vendor.{$action}", 'vendor', $id, $reason, 'vendor',
            fn ($http) => $http->post("/api/internal/vendors/{$id}/{$action}", ['reason' => $reason, 'actor_id' => $request->user()->id]));
    }

    public function productAction(Request $request, int $id, string $action): JsonResponse
    {
        $reason = $this->reason($request, $action === 'reject');

        return $this->act($request, "product.{$action}", 'product', $id, $reason, 'product',
            fn ($http) => $http->post("/api/internal/products/{$id}/moderate", ['status' => $action === 'approve' ? 'active' : 'rejected', 'reason' => $reason]));
    }

    public function refund(Request $request, int $orderId, int $subOrderId): JsonResponse
    {
        $reason = $this->reason($request, true);

        return $this->act($request, 'order.refund', 'sub_order', $subOrderId, $reason, 'order',
            fn ($http) => $http->post("/api/internal/orders/{$orderId}/sub-orders/{$subOrderId}/refund", ['reason' => $reason, 'actor_id' => $request->user()->id]),
            ['order_id' => $orderId]);
    }

    public function holdPayouts(Request $request, int $vendorId): JsonResponse
    {
        $reason = $this->reason($request, true);

        return $this->act($request, 'payout.hold', 'vendor', $vendorId, $reason, 'payout',
            fn ($http) => $http->post("/api/internal/payouts/vendors/{$vendorId}/hold", ['reason' => $reason]));
    }

    public function releasePayouts(Request $request, int $vendorId): JsonResponse
    {
        $reason = $this->reason($request, true);

        return $this->act($request, 'payout.release_hold', 'vendor', $vendorId, $reason, 'payout',
            fn ($http) => $http->delete("/api/internal/payouts/vendors/{$vendorId}/hold"));
    }

    public function hideReview(Request $request, int $id): JsonResponse
    {
        $reason = $this->reason($request, true);

        return $this->act($request, 'review.hide', 'review', $id, $reason, 'review',
            fn ($http) => $http->post("/api/internal/reviews/{$id}/hide", ['reason' => $reason]));
    }

    public function roles(Request $request, int $userId): JsonResponse
    {
        $reason = $this->reason($request, true);
        $data = $request->validate(['add' => ['array'], 'add.*' => ['string'], 'remove' => ['array'], 'remove.*' => ['string']]);

        abort_if($userId === $request->user()->id && in_array('admin', $data['remove'] ?? [], true), 422, 'You cannot remove your own admin role.');

        return $this->act($request, 'user.roles', 'user', $userId, $reason, 'auth',
            fn ($http) => $http->post("/api/internal/auth/users/{$userId}/roles", $data), $data);
    }

    // Plumbing

    private function reason(Request $request, bool $required): ?string
    {
        return $request->validate(['reason' => [$required ? 'required' : 'nullable', 'string', 'max:500']])['reason'] ?? null;
    }

    private function read(string $service, callable $call): JsonResponse
    {
        return $this->forward($service, $call)[0];
    }

    private function act(Request $request, string $action, string $type, int|string $id, ?string $reason, string $service, callable $call, array $payload = []): JsonResponse
    {
        [$response, $ok, $error] = $this->forward($service, $call);

        AuditLog::create([
            'actor_id' => $request->user()->id,
            'actor_email' => $request->user()->email,
            'action' => $action,
            'target_type' => $type,
            'target_id' => (string) $id,
            'reason' => $reason,
            'payload' => $payload ?: null,
            'outcome' => $ok ? 'succeeded' : 'failed',
            'error' => $error,
        ]);

        return $response;
    }

    /** Pass the owning service's answer through; its 4xx stay 4xx, its failures become 502. */
    private function forward(string $service, callable $call): array
    {
        try {
            $response = $call(Internal::http());
        } catch (ConnectionException $e) {
            return [response()->json(['message' => ucfirst($service).' service is unavailable.'], 502), false, $e->getMessage()];
        }

        if ($response->successful()) {
            return [response()->json($response->json(), $response->status()), true, null];
        }

        $status = $response->status() >= 500 ? 502 : $response->status();
        $message = $response->json('message') ?: ucfirst($service).' service error.';

        return [response()->json(['message' => $message, 'errors' => $response->json('errors')], $status), false, $message];
    }
}
