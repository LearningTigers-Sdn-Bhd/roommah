<?php

declare(strict_types=1);

namespace App\Enums\Webhooks;

enum WebhookDeliveryStatus: string
{
    /** Queued, not tried yet. */
    case Pending = 'pending';
    /** A try failed. Another is due at next_attempt_at. */
    case Retrying = 'retrying';
    case Delivered = 'delivered';
    /** The endpoint answered 4xx (not 408 or 429). Not tried again. */
    case Refused = 'refused';
    /** Five tries failed, or the endpoint was off when a try was due. */
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::Refused, self::Failed], true);
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Pending => in_array($next, [self::Retrying, self::Delivered, self::Refused, self::Failed], true),
            self::Retrying => in_array($next, [self::Retrying, self::Delivered, self::Refused, self::Failed, self::Pending], true),
            self::Refused, self::Failed => $next === self::Pending,
            self::Delivered => false,
        };
    }
}
