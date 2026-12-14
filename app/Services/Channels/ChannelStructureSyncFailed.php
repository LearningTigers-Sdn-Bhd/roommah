<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Integrations\Channex\ChannexRequestFailed;
use RuntimeException;

/**
 * The structure sync stopped part-way. `partial` holds the ids Channex gave before it stopped, so the next run updates
 * them instead of creating duplicates.
 */
final class ChannelStructureSyncFailed extends RuntimeException
{
    /**
     * @param  array{property_id: string|null, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}  $partial
     */
    public function __construct(
        string $message,
        public readonly array $partial,
        public readonly bool $retryLater = false,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Channex refused a request; the message names the status and the details it gave.
     *
     * @param  array{property_id: string|null, room_types: array<int, array{id: string, rate_plans: array<int, string>}>}  $partial
     */
    public static function fromRefusal(ChannexRequestFailed $exception, array $partial): self
    {
        $details = $exception->errors['details'] ?? null;

        return new self(
            $details === null
                ? __('Channex refused the request (:status).', ['status' => $exception->status])
                : __('Channex refused the request (:status): :details', ['status' => $exception->status, 'details' => json_encode($details, JSON_UNESCAPED_UNICODE)]),
            $partial,
            previous: $exception,
        );
    }
}
