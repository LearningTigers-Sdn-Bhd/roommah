<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Models\CityLedger\ArInvoice;

/**
 * Outcome of a city ledger document action: the document, or a refusal code with its details.
 */
final readonly class ArInvoiceResult
{
    public const string REFUSAL_FOLIO_NOT_OPEN = 'folio_not_open';

    public const string REFUSAL_UNITS_IN_HOUSE = 'units_in_house';

    public const string REFUSAL_RECEIVES_SCHEDULED_CHARGES = 'folio_receives_scheduled_charges';

    public const string REFUSAL_NO_COMPANY_PAYER = 'no_company_payer';

    public const string REFUSAL_DIRECT_BILL_NOT_ALLOWED = 'direct_bill_not_allowed';

    public const string REFUSAL_NOTHING_TO_SETTLE = 'nothing_to_settle';

    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_NOT_AN_OPEN_INVOICE = 'not_an_open_invoice';

    public const string REFUSAL_AMOUNT_INVALID = 'amount_invalid';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_CREDIT_EXCEEDS_BALANCE = 'credit_exceeds_balance';

    public const string REFUSAL_INVOICE_NOT_VOIDABLE = 'invoice_not_voidable';

    public const string REFUSAL_ALREADY_VOID = 'already_void';

    public const string REFUSAL_FOLIO_HAS_INVOICE = 'folio_has_ar_invoice';

    public const string REFUSAL_ONLINE_REFUND_PENDING = 'online_refund_pending';

    /**
     * @param  list<string>  $details
     */
    private function __construct(
        public ?ArInvoice $invoice,
        public ?string $refusal,
        public array $details = [],
    ) {}

    /**
     * @param  list<string>  $details
     */
    public static function done(ArInvoice $invoice, array $details = []): self
    {
        return new self($invoice, null, $details);
    }

    /**
     * @param  list<string>  $details
     */
    public static function refused(string $code, array $details = []): self
    {
        return new self(null, $code, $details);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
