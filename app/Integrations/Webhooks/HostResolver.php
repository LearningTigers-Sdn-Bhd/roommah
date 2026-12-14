<?php

declare(strict_types=1);

namespace App\Integrations\Webhooks;

/** Looks up the addresses a host name points to. Tests replace it, so no test needs real DNS. */
interface HostResolver
{
    /** @return list<string> IPv4 and IPv6 addresses, in the order DNS gave them. */
    public function resolve(string $host): array;
}
