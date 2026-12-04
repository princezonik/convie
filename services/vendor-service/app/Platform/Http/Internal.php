<?php

namespace App\Platform\Http;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client for calling another service through the internal gateway.
 */
class Internal
{
    public static function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('platform.internal_gateway_url'), '/'))
            ->timeout(config('platform.internal_timeout', 3))
            ->acceptJson()
            ->withHeaders([
                'X-Service-Key' => (string) config('platform.internal_service_key'),
                'X-Request-Id' => RequestId::current(),
                'X-Calling-Service' => (string) config('platform.service'),
            ]);
    }

    /**
     * Throw ServiceUnavailable unless the response is successful or one of the allowed statuses.
     */
    public static function expect(Response $response, string $service, array $allowedStatuses = []): Response
    {
        if ($response->successful() || in_array($response->status(), $allowedStatuses, true)) {
            return $response;
        }

        throw new ServiceUnavailable($service, $response->status(), (string) $response->json('message'));
    }

    /**
     * Run a call and turn connection failures into ServiceUnavailable.
     */
    public static function call(string $service, callable $callback, array $allowedStatuses = []): Response
    {
        try {
            $response = $callback(self::http());
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new ServiceUnavailable($service, 0, $e->getMessage());
        }

        return self::expect($response, $service, $allowedStatuses);
    }
}
