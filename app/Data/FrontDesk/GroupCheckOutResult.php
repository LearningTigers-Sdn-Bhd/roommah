<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

/**
 * Result of executing an atomic group check-out operation.
 */
final readonly class GroupCheckOutResult
{
    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_NOTHING_SELECTED = 'nothing_selected';

    public const string REFUSAL_DUPLICATE_UNIT = 'duplicate_unit';

    public const string REFUSAL_UNIT_NOT_IN_RESERVATION = 'unit_not_in_reservation';

    public const string REFUSAL_ROW_NOT_ELIGIBLE = 'row_not_eligible';

    public const string REFUSAL_INCOMPATIBLE_CHOICES = 'incompatible_choices';

    public const string REFUSAL_UNAUTHORIZED = 'unauthorized';

    public const string REFUSAL_NO_OPEN_MASTER = 'no_open_master';

    public const string REFUSAL_WRONG_PAYER = 'wrong_payer';

    public const string REFUSAL_STALE_AMOUNT = 'stale_amount';

    public const string REFUSAL_REFERENCE_REQUIRED = 'reference_required';

    public const string REFUSAL_PAYMENT_METHOD_INVALID = 'payment_method_invalid';

    public const string REFUSAL_IDEMPOTENCY_CONFLICT = 'idempotency_conflict';

    public const string REFUSAL_PAYMENT_FAILED = 'payment_failed';

    public const string REFUSAL_REFUND_FAILED = 'refund_failed';

    public const string REFUSAL_TRANSFER_FAILED = 'transfer_failed';

    public const string REFUSAL_CHECK_OUT_FAILED = 'check_out_failed';

    public const string REFUSAL_FOLIO_CLOSED = 'folio_closed';

    public const string REFUSAL_CITY_LEDGER_DEFERRED = 'city_ledger_deferred';

    /**
     * @param  list<int>  $checkedOutUnitIds
     * @param  list<int>  $settledUnitIds
     * @param  list<int>  $paymentIds
     */
    private function __construct(
        public bool $succeeded,
        public ?string $refusal = null,
        public ?int $refusedUnitId = null,
        public ?string $detail = null,
        public array $checkedOutUnitIds = [],
        public array $settledUnitIds = [],
        public array $paymentIds = [],
        public string $collectedTotal = '0.00',
        public string $refundedTotal = '0.00',
        public string $movedTotal = '0.00',
        public bool $replayed = false,
    ) {}

    /**
     * @param  list<int>  $checkedOutUnitIds
     * @param  list<int>  $settledUnitIds
     * @param  list<int>  $paymentIds
     */
    public static function done(
        array $checkedOutUnitIds,
        array $settledUnitIds,
        array $paymentIds,
        string $collectedTotal,
        string $refundedTotal,
        string $movedTotal,
        bool $replayed = false,
    ): self {
        return new self(
            succeeded: true,
            checkedOutUnitIds: $checkedOutUnitIds,
            settledUnitIds: $settledUnitIds,
            paymentIds: $paymentIds,
            collectedTotal: $collectedTotal,
            refundedTotal: $refundedTotal,
            movedTotal: $movedTotal,
            replayed: $replayed,
        );
    }

    public static function refused(string $refusal, ?int $unitId = null, ?string $detail = null): self
    {
        return new self(
            succeeded: false,
            refusal: $refusal,
            refusedUnitId: $unitId,
            detail: $detail,
        );
    }

    public function isRefused(): bool
    {
        return ! $this->succeeded;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'succeeded' => $this->succeeded,
            'refusal' => $this->refusal,
            'refused_unit_id' => $this->refusedUnitId,
            'detail' => $this->detail,
            'checked_out_unit_ids' => $this->checkedOutUnitIds,
            'settled_unit_ids' => $this->settledUnitIds,
            'payment_ids' => $this->paymentIds,
            'collected_total' => $this->collectedTotal,
            'refunded_total' => $this->refundedTotal,
            'moved_total' => $this->movedTotal,
            'replayed' => $this->replayed,
        ];
    }
}
