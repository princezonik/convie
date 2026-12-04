<?php

namespace App\Platform\Http;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A service this one depends on failed. Rendered as 503 so callers never
 * mistake it for their own error.
 */
class ServiceUnavailable extends RuntimeException
{
    public function __construct(
        public readonly string $service,
        public readonly int $status,
        public readonly string $detail = '',
    ) {
        parent::__construct("{$service}-service failed (HTTP {$status}): {$detail}");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => ucfirst($this->service).' service is unavailable. Please try again.',
        ], 503);
    }
}
