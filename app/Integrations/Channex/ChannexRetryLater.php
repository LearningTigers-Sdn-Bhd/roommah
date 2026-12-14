<?php

declare(strict_types=1);

namespace App\Integrations\Channex;

use RuntimeException;

/**
 * Channex cannot take the call now: a rate limit, an outage or a network error. The work stays waiting and is retried
 * after `retryAfter` seconds.
 */
final class ChannexRetryLater extends RuntimeException
{
    public function __construct(string $message, public readonly int $retryAfter = 60, public readonly ?int $status = null)
    {
        parent::__construct($message, $status ?? 0);
    }
}
