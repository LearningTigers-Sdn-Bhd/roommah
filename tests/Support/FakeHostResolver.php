<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Integrations\Webhooks\HostResolver;

/** Answers DNS from a table, so no test needs real DNS and a host can be moved to a private address. */
final class FakeHostResolver implements HostResolver
{
    /** @var array<string, list<string>> */
    public array $answers = [];

    public function resolve(string $host): array
    {
        return $this->answers[$host] ?? [];
    }
}
