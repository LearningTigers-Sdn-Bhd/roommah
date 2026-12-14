<?php

declare(strict_types=1);

namespace App\Enums\Payments;

/**
 * The status of a Curlec payment attempt. Failed can still become Paid, because a guest retries on the same order.
 */
enum GatewayPaymentStatus: string
{
    case Created = 'created';
    case Paid = 'paid';
    case Failed = 'failed';

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Created => [self::Paid, self::Failed],
            self::Failed => [self::Paid],
            self::Paid => [],
        }, true);
    }
}
