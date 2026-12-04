<?php

namespace App\Gateways;

/**
 * Picks gateways by country (PRD routing table) and builds them from config.
 */
class GatewayManager
{
    private array $instances = [];

    public function get(string $name): PaymentGateway
    {
        return $this->instances[$name] ??= match ($name) {
            'paystack' => new PaystackGateway(config('payments.gateways.paystack')),
            'flutterwave' => new FlutterwaveGateway(config('payments.gateways.flutterwave')),
            'fake' => new FakeGateway(config('payments.gateways.fake')),
            default => throw new \InvalidArgumentException("Unknown gateway {$name}"),
        };
    }

    /** @return string[] gateway names to try, in order */
    public function routeFor(string $country): array
    {
        if ($override = config('payments.override')) {
            return [$override];
        }

        $routing = config('payments.routing');

        return array_values(array_filter(
            $routing[$country] ?? $routing['default'],
            fn ($name) => $this->configured($name),
        ));
    }

    public function configured(string $name): bool
    {
        return $name === 'fake' || ! empty(config("payments.gateways.{$name}.secret_key"));
    }

    public function swap(string $name, PaymentGateway $gateway): void
    {
        $this->instances[$name] = $gateway;
    }
}
