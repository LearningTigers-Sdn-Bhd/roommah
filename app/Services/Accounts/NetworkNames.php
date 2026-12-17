<?php

declare(strict_types=1);

namespace App\Services\Accounts;

/**
 * Names the network of an IP address from its ASN, which Cloudflare sends in the `X-Client-ASN` header. Only the main
 * Malaysian networks are named; any other number shows as `AS{number}`.
 */
final class NetworkNames
{
    private const array NAMES = [
        4788 => 'TM / Unifi',
        9534 => 'Maxis',
        10030 => 'Celcom',
        4818 => 'Digi',
        38466 => 'U Mobile',
        9930 => 'TIME',
    ];

    public function name(?int $asn): ?string
    {
        return $asn === null ? null : self::NAMES[$asn] ?? 'AS'.$asn;
    }
}
