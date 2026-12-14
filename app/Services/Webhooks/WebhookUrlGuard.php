<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Integrations\Webhooks\HostResolver;
use RuntimeException;

/**
 * SEC-08. A webhook URL must be https and must resolve only to public addresses. Checked when it is saved, and again
 * at every send, because DNS can change. Returns the address the send must connect to.
 */
final class WebhookUrlGuard
{
    /** @var list<string> IPv4 ranges that are never a public receiver. Includes CGNAT and cloud metadata (169.254/16). */
    private const array BLOCKED_V4 = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4',
    ];

    /** @var list<string> IPv6 ranges that are never a public receiver. */
    private const array BLOCKED_V6 = ['::/128', '::1/128', 'fc00::/7', 'fe80::/10', 'ff00::/8', '64:ff9b::/96', '2002::/16'];

    public function __construct(private readonly HostResolver $resolver) {}

    /** @throws RuntimeException When the URL may not be called. The message names the reason, never the address. */
    public function pinnedAddress(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || blank($parts['host'] ?? null) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException(__('The URL must start with https:// and have no user name or password.'));
        }
        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            throw new RuntimeException(__('Only the standard https port (443) is allowed.'));
        }

        $addresses = $this->resolver->resolve((string) $parts['host']);
        if ($addresses === []) {
            throw new RuntimeException(__('The host name does not resolve.'));
        }
        foreach ($addresses as $address) {
            if ($this->blocked($address)) {
                throw new RuntimeException(__('The host points to a private or internal address, which is not allowed.'));
            }
        }

        return $addresses[0];
    }

    private function blocked(string $address): bool
    {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return true;
        }
        if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\0", 10)."\xff\xff") {
            return $this->inRanges(inet_ntop(substr($packed, 12)) ?: '', self::BLOCKED_V4);
        }

        return $this->inRanges($address, strlen($packed) === 4 ? self::BLOCKED_V4 : self::BLOCKED_V6);
    }

    /** @param  list<string>  $ranges */
    private function inRanges(string $address, array $ranges): bool
    {
        $packed = @inet_pton($address);
        if ($packed === false) {
            return true;
        }
        foreach ($ranges as $range) {
            [$network, $bits] = explode('/', $range);
            $net = inet_pton($network);
            if ($net === false || strlen($net) !== strlen($packed)) {
                continue;
            }
            $fullBytes = intdiv((int) $bits, 8);
            $remainder = (int) $bits % 8;
            if (substr($packed, 0, $fullBytes) !== substr($net, 0, $fullBytes)) {
                continue;
            }
            if ($remainder === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $remainder)) & 0xFF;
            if ((ord($packed[$fullBytes]) & $mask) === (ord($net[$fullBytes]) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
