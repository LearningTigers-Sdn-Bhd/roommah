<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

/**
 * Maps city ledger document refusal codes to messages staff can act on.
 */
final class ArInvoiceRefusals
{
    /**
     * @param  list<string>  $details
     */
    public function message(string $code, array $details = []): string
    {
        $extra = $details === [] ? '' : ' '.implode(' ', $details);

        return match ($code) {
            ArInvoiceResult::REFUSAL_FOLIO_NOT_OPEN => __('This folio is not open. Reload the page to see its current status.'),
            ArInvoiceResult::REFUSAL_UNITS_IN_HOUSE => $details === []
                ? __('Check out every unit still in-house before settling this folio.')
                : __(':rooms still in-house. Check out all units first.', ['rooms' => implode(', ', $details)]),
            ArInvoiceResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES => __('A live unit still routes unposted charges to this folio. Move that routing away, or settle after the last night posts.'),
            ArInvoiceResult::REFUSAL_NO_COMPANY_PAYER => __('This folio has no company payer. Set the company first.'),
            ArInvoiceResult::REFUSAL_DIRECT_BILL_NOT_ALLOWED => __('This company is suspended or does not bill to its account.'),
            ArInvoiceResult::REFUSAL_ONLINE_REFUND_PENDING => __('An online refund is still pending on this folio. Settle after it finishes.'),
            ArInvoiceResult::REFUSAL_NOTHING_TO_SETTLE => __('This folio has nothing to settle.'),
            ArInvoiceResult::REFUSAL_NO_BUSINESS_DATE => __('No open business date is available. Open a business date before settling.'),
            ArInvoiceResult::REFUSAL_NOT_AN_OPEN_INVOICE => __('Only a live invoice can take a credit note.'),
            ArInvoiceResult::REFUSAL_AMOUNT_INVALID => __('Enter a positive amount with at most two decimals.'),
            ArInvoiceResult::REFUSAL_REASON_REQUIRED => __('Enter a reason for the credit note.'),
            ArInvoiceResult::REFUSAL_CREDIT_EXCEEDS_BALANCE => __('The credit cannot be more than the invoice balance.'.$extra),
            ArInvoiceResult::REFUSAL_INVOICE_NOT_VOIDABLE => __('This document cannot be voided.'.$extra),
            ArInvoiceResult::REFUSAL_ALREADY_VOID => __('This document is already void.'),
            default => __('This action could not be completed. Reload the page and try again.'),
        };
    }
}
