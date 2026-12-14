<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Models\Folio\FolioLine;
use App\Models\Payments\Payment;

/**
 * Result of recording, refunding, or voiding a payment.
 */
final readonly class PaymentResult
{
    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_FOLIO_NOT_OPEN = 'folio_not_open';

    public const string REFUSAL_DEPOSIT_ON_UNIT_ONLY = 'deposit_on_unit_only';

    public const string REFUSAL_PURPOSE_NOT_OFFERED = 'purpose_not_offered';

    public const string REFUSAL_ADVANCE_ON_MASTER = 'advance_on_master';

    public const string REFUSAL_METHOD_NOT_AVAILABLE = 'method_not_available';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_REFERENCE_REQUIRED = 'reference_required';

    public const string REFUSAL_SERVICE_DATE_INVALID = 'service_date_invalid';

    public const string REFUSAL_RECEIVED_ON_IN_FUTURE = 'received_on_in_future';

    public const string REFUSAL_PAYMENT_NOT_FOUND = 'payment_not_found';

    public const string REFUSAL_NOT_REFUNDABLE = 'not_refundable';

    public const string REFUSAL_REFUND_EXCEEDS_PAYMENT = 'refund_exceeds_payment';

    public const string REFUSAL_OTHER_METHOD_NOT_ALLOWED = 'other_method_not_allowed';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_REFUND_METHOD_MISMATCH = 'refund_method_mismatch';

    public const string REFUSAL_VOID_HAS_REFUND = 'void_has_refund';

    public const string REFUSAL_VOID_NOT_SAME_DAY = 'void_not_same_day';

    public const string REFUSAL_ONLINE_REFUND_ONLY = 'online_refund_only';

    public const string REFUSAL_CREDIT_NOT_REFUNDABLE = 'credit_not_refundable';

    public const string REFUSAL_MISSING_PRICING_CONFIG = 'missing_pricing_config';

    public const string REFUSAL_MISSING_TRANSACTION_CODE = 'missing_transaction_code';

    /**
     * @param  list<FolioLine>  $lines
     */
    private function __construct(
        public ?Payment $payment,
        public array $lines,
        public bool $replayed,
        public ?string $refusal,
        public ?string $message = null,
        public bool $requested = false,
    ) {}

    /**
     * @param  list<FolioLine>  $lines
     */
    public static function recorded(Payment $payment, array $lines): self
    {
        return new self($payment, $lines, false, null);
    }

    public static function requested(): self
    {
        return new self(null, [], false, null, requested: true);
    }

    public static function replayed(Payment $payment): self
    {
        return new self($payment, [], true, null);
    }

    public static function refused(string $refusal, ?string $message = null): self
    {
        return new self(null, [], false, $refusal, $message);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
