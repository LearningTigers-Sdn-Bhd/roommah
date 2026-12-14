<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

use App\Models\BookingEngine\BookingHold;

/**
 * A hold that was kept, or the stable refusal code with a message that is safe to show.
 */
final readonly class BookingHoldResult
{
    public const string REFUSAL_GUEST_IP_REQUIRED = 'guest_ip_required';

    public const string REFUSAL_OUTSIDE_WINDOW = 'outside_window';

    public const string REFUSAL_PLAN_NOT_AVAILABLE = 'plan_not_available';

    public const string REFUSAL_NOT_AVAILABLE = 'not_available';

    public const string REFUSAL_HOLD_LIMIT_REACHED = 'hold_limit_reached';

    public const string REFUSAL_PRICE_CHANGED = 'price_changed';

    private function __construct(
        public ?BookingHold $hold,
        public ?string $deskTotal,
        public ?string $refusal,
        public ?string $message,
        public ?string $currentTotal = null,
    ) {}

    public static function held(BookingHold $hold, ?string $deskTotal): self
    {
        return new self($hold, $deskTotal, null, null);
    }

    public static function refused(string $refusal, string $message, ?string $currentTotal = null): self
    {
        return new self(null, null, $refusal, $message, $currentTotal);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
