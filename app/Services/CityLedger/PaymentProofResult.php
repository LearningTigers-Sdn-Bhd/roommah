<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\CityLedger\ArPayment;
use App\Models\Payments\Payment;

/**
 * Outcome of accepting a payment slip: the recorded money, or the reason nothing was recorded.
 */
final readonly class PaymentProofResult
{
    public const string REFUSAL_ALREADY_REVIEWED = 'already_reviewed';

    public const string REFUSAL_NO_TARGET = 'no_target';

    public const string REFUSAL_NO_METHOD = 'no_method';

    public const string REFUSAL_PAYMENT_FAILED = 'payment_failed';

    private function __construct(
        public ?ArPayment $arPayment,
        public ?Payment $folioPayment,
        public ?string $refusal,
    ) {}

    public static function acceptedOnAccount(ArPayment $payment): self
    {
        return new self($payment, null, null);
    }

    public static function acceptedOnFolio(Payment $payment): self
    {
        return new self(null, $payment, null);
    }

    public static function refused(string $code): self
    {
        return new self(null, null, $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
