<?php

declare(strict_types=1);

namespace App\Integrations\MyInvois;

use RuntimeException;
use Throwable;

/**
 * Status 0 means no answer (timeout or dropped connection). 5xx and 408 are the same: the outcome is unknown.
 */
class MyInvoisApiException extends RuntimeException
{
    /** @param  array<string, mixed>|string|null  $responseBody */
    public function __construct(string $message, public readonly int $statusCode, public readonly array|string|null $responseBody = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $statusCode, $previous);
    }

    /** A timeout, a dropped connection, a server error or 408: LHDN may still have the document. */
    public function outcomeUnknown(): bool
    {
        return $this->statusCode === 0 || $this->statusCode === 408 || $this->statusCode >= 500;
    }
}
