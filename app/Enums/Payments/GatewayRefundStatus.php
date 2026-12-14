<?php

declare(strict_types=1);

namespace App\Enums\Payments;

enum GatewayRefundStatus: string
{
    case Pending = 'pending';
    case Processed = 'processed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Refund pending'),
            self::Processed => __('Refunded'),
            self::Failed => __('Refund failed'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Processed => 'success',
            self::Failed => 'danger',
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, match ($this) {
            self::Pending => [self::Processed, self::Failed],
            self::Failed => [self::Pending],
            self::Processed => [],
        }, true);
    }
}
