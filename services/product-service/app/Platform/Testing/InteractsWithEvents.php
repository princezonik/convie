<?php

namespace App\Platform\Testing;

use App\Platform\Events\EventDispatcher;
use App\Platform\Events\Events;
use App\Platform\Events\OutboxMessage;
use PHPUnit\Framework\Assert;

trait InteractsWithEvents
{
    /** Deliver an event to this service's handlers, as the worker would. */
    protected function deliverEvent(string $type, array $data, ?string $id = null): string
    {
        $envelope = Events::envelope($type, $data);

        if ($id) {
            $envelope['id'] = $id;
        }

        return app(EventDispatcher::class)->dispatch($envelope);
    }

    /** @return array<int, array> data of every published event of this type */
    protected function publishedEvents(string $type): array
    {
        return OutboxMessage::where('type', $type)->orderBy('id')->get()
            ->map(fn (OutboxMessage $m) => $m->envelope['data'])->all();
    }

    protected function assertEventPublished(string $type, ?callable $matches = null): array
    {
        $events = $this->publishedEvents($type);
        Assert::assertNotEmpty($events, "Expected a '{$type}' event to be published.");

        if ($matches) {
            $found = array_values(array_filter($events, $matches));
            Assert::assertNotEmpty($found, "No '{$type}' event matched the expectation.");

            return $found[0];
        }

        return $events[0];
    }

    protected function assertEventNotPublished(string $type): void
    {
        Assert::assertEmpty($this->publishedEvents($type), "Did not expect a '{$type}' event.");
    }

    /** A user as auth-service's validate endpoint would describe them. */
    protected function fakeAuthUser(int $id, array $roles = ['buyer'], array $extra = []): array
    {
        return array_merge([
            'id' => $id,
            'name' => 'User '.$id,
            'email' => "user{$id}@example.com",
            'roles' => $roles,
            'email_verified' => true,
        ], $extra);
    }

    /** Authenticate the next requests as this user without calling auth-service. */
    protected function actingAsUser(int $id, array $roles = ['buyer'], array $extra = []): static
    {
        $token = 'test-token-'.$id.'-'.implode('-', $roles);
        \Illuminate\Support\Facades\Cache::put('auth:token:'.hash('sha256', $token), $this->fakeAuthUser($id, $roles, $extra), 3600);

        return $this->withToken($token);
    }
}
