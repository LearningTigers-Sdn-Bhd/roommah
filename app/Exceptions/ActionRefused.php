<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Thrown by Actions for expected business refusals (wrong status, already taken,
 * closed business date) so any open database transaction rolls back cleanly.
 */
final class ActionRefused extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'action_refused',
        public readonly int $status = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function because(
        string $message,
        string $errorCode = 'action_refused',
        int $status = 422,
    ): self {
        return new self($message, $errorCode, $status);
    }
}
