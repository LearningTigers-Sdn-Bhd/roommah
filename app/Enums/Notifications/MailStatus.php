<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum MailStatus: string
{
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Bounced = 'bounced';
    case Complained = 'complained';
    case Failed = 'failed';
    case Suppressed = 'suppressed';

    public function label(): string
    {
        return match ($this) {
            self::Sent => __('Sent'),
            self::Delivered => __('Delivered'),
            self::Bounced => __('Bounced'),
            self::Complained => __('Complained'),
            self::Failed => __('Failed'),
            self::Suppressed => __('Suppressed'),
        };
    }

    /**
     * Delivery webhook transition rules. Repeated or late events change nothing.
     */
    public function canTransitionTo(self $status): bool
    {
        return match ($this) {
            self::Sent => $status !== self::Sent,
            self::Delivered => in_array($status, [self::Bounced, self::Complained], true),
            default => false,
        };
    }
}
