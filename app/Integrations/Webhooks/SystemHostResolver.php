<?php

declare(strict_types=1);

namespace App\Integrations\Webhooks;

final class SystemHostResolver implements HostResolver
{
    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        $addresses = [];
        foreach ([DNS_A, DNS_AAAA] as $type) {
            // A failed lookup returns false: no addresses, so the URL is refused.
            foreach ((array) @dns_get_record($host, $type) as $record) {
                $address = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($address)) {
                    $addresses[] = $address;
                }
            }
        }

        return $addresses;
    }
}
