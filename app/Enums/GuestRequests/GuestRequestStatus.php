<?php

declare(strict_types=1);

namespace App\Enums\GuestRequests;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GuestRequestStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::InProgress => __('In progress'),
            self::Resolved => __('Resolved'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Open => in_array($next, [self::InProgress, self::Resolved, self::Cancelled], true),
            self::InProgress => in_array($next, [self::Open, self::Resolved, self::Cancelled], true),
            self::Resolved, self::Cancelled => $next === self::Open,
        };
    }

    public function isOpenWork(): bool
    {
        return $this === self::Open || $this === self::InProgress;
    }
}
