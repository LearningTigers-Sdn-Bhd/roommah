<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\CityLedger\ArAllocation;
use App\Models\CityLedger\ArPayment;

/**
 * Outcome of a city ledger payment action: the payment (and any allocations), a replay, or a refusal.
 */
final readonly class ArPaymentResult
{
    public const string REFUSAL_METHOD_NOT_AVAILABLE = 'method_not_available';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_REFERENCE_REQUIRED = 'reference_required';

    public const string REFUSAL_DATE_IN_FUTURE = 'date_in_future';

    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_IDEMPOTENCY_CONFLICT = 'idempotency_conflict';

    public const string REFUSAL_PAYMENT_NOT_ALLOCATABLE = 'payment_not_allocatable';

    public const string REFUSAL_INVOICE_NOT_ALLOCATABLE = 'invoice_not_allocatable';

    public const string REFUSAL_EXCEEDS_INVOICE_BALANCE = 'exceeds_invoice_balance';

    public const string REFUSAL_EXCEEDS_UNALLOCATED = 'exceeds_unallocated';

    public const string REFUSAL_ALREADY_REVERSED = 'already_reversed';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_PAYMENT_HAS_ALLOCATIONS = 'payment_has_allocations';

    public const string REFUSAL_ALREADY_VOID = 'already_void';

    /**
     * @param  list<ArAllocation>  $allocations
     */
    private function __construct(
        public ?ArPayment $payment,
        public ?string $refusal,
        public array $allocations = [],
        public bool $replayed = false,
    ) {}

    /**
     * @param  list<ArAllocation>  $allocations
     */
    public static function done(ArPayment $payment, array $allocations = []): self
    {
        return new self($payment, null, $allocations);
    }

    /**
     * @param  list<ArAllocation>  $allocations
     */
    public static function replayed(ArPayment $payment, array $allocations = []): self
    {
        return new self($payment, null, $allocations, true);
    }

    public static function refused(string $code): self
    {
        return new self(null, $code);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
