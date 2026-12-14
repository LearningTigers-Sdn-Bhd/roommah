<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

use App\Models\Payments\GatewayPayment;

/**
 * A Curlec order the guest can pay, or why one cannot start.
 */
final readonly class BookingHoldPaymentResult
{
    public const string REFUSAL_PROPERTY_NOT_FOUND = 'property_not_found';

    public const string REFUSAL_HOLD_NOT_OPEN = 'hold_not_open';

    public const string REFUSAL_RETURN_URL_NOT_ALLOWED = 'return_url_not_allowed';

    public const string REFUSAL_PAYMENT_UNAVAILABLE = 'payment_unavailable';

    public const string REFUSAL_PAY_AT_PROPERTY = 'pay_at_property';

    private function __construct(
        public ?GatewayPayment $payment,
        public ?string $refusal,
        public ?string $message,
    ) {}

    public static function started(GatewayPayment $payment): self
    {
        return new self($payment, null, null);
    }

    public static function refused(string $refusal, string $message): self
    {
        return new self(null, $refusal, $message);
    }
}
