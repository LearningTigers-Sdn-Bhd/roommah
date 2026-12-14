<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

/**
 * A cancelled booking with the refund asked of Curlec, or why nothing was written.
 */
final readonly class CancelBookingOnlineResult
{
    public const string REFUSAL_CANNOT_CANCEL = 'cannot_cancel';

    public const string REFUSAL_REFUND_CHANGED = 'refund_changed';

    public const string REFUSAL_CANCELLATION_REFUSED = 'cancellation_refused';

    private function __construct(
        public ?string $refund,
        public ?string $refusal,
        public ?string $message,
        public ?string $currentRefund = null,
    ) {}

    public static function done(string $refund): self
    {
        return new self($refund, null, null);
    }

    public static function closed(string $message): self
    {
        return new self(null, self::REFUSAL_CANNOT_CANCEL, $message);
    }

    public static function refundChanged(string $currentRefund): self
    {
        return new self(null, self::REFUSAL_REFUND_CHANGED, __('The refund has changed. Check the new amount.'), $currentRefund);
    }

    public static function refused(): self
    {
        return new self(null, self::REFUSAL_CANCELLATION_REFUSED, __('This booking could not be cancelled online. Please contact the property.'));
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
