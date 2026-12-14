<?php

declare(strict_types=1);

namespace App\Integrations\Ttlock;

use RuntimeException;

final class TtlockFailure extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $retryable,
        public readonly bool $duplicate = false,
    ) {
        parent::__construct($message);
    }

    public static function invalidResponse(): self
    {
        return new self('TTLock returned an incomplete response. Try again shortly.', true);
    }

    public static function ensureUsableHttpStatus(int $status): void
    {
        if ($status >= 500 || in_array($status, [408, 425, 429], true)) {
            throw new self('TTLock is temporarily unavailable. Try again shortly.', true);
        }
        if ($status >= 300 && $status < 400) {
            throw new self('TTLock redirected the request. Check the configured API region.', false);
        }
        if ($status === 401 || $status === 403) {
            throw new self('TTLock denied access. Check the connection and lock permissions.', false);
        }
    }

    public static function refused(int $code): self
    {
        return match ($code) {
            10000, 10001 => new self('TTLock rejected the application credentials. Check the configured client ID and secret.', false),
            10003, 10004, 10011 => new self('The TTLock sign-in is no longer valid. Reconnect the TTLock account.', false),
            10007 => new self('TTLock rejected the sign-in. Check the TTLock app username and password.', false),
            20002, -2018 => new self('TTLock denied access. Use an account that administers the lock.', false),
            30006, 90000 => new self('TTLock is temporarily unavailable. Try again shortly.', true),
            30007 => new self('The TTLock account reached its monthly API limit. Check the developer account.', false),
            30008 => new self('The TTLock account belongs to another API region. Check the configured API URL.', false),
            80000 => new self('TTLock rejected the request time. Check the application server clock.', false),
            -2012, -4037 => new self('TTLock could not find the gateway for this lock. Check its pairing in the TTLock app.', false),
            -3002, -3003, -3036, -3037 => new self('The TTLock lock or gateway is offline or busy. Check it and try again.', true),
            -2032, -3006, -3045 => new self('TTLock rejected this PIN format. Use digits supported by the lock.', false),
            -3007 => new self('This PIN already exists on the TTLock lock. Check the lock in the TTLock app.', false, duplicate: true),
            -3009, -4056 => new self('The TTLock lock is full. Remove an unused PIN before trying again.', false),
            default => new self('TTLock refused the request. Check the lock and account settings.', false),
        };
    }
}
