<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

/**
 * Maps city ledger payment refusal codes to messages staff can act on.
 */
final class ArPaymentRefusals
{
    public function message(string $code): string
    {
        return match ($code) {
            ArPaymentResult::REFUSAL_METHOD_NOT_AVAILABLE => __('Pick an active payment method of this property.'),
            ArPaymentResult::REFUSAL_AMOUNT_INVALID => __('Enter a positive amount with at most two decimals.'),
            ArPaymentResult::REFUSAL_REFERENCE_REQUIRED => __('This method needs a bank reference.'),
            ArPaymentResult::REFUSAL_DATE_IN_FUTURE => __('The received date cannot be in the future.'),
            ArPaymentResult::REFUSAL_NO_BUSINESS_DATE => __('No open business date is available. Open a business date before recording.'),
            ArPaymentResult::REFUSAL_IDEMPOTENCY_CONFLICT => __('This submission reference was already used for a different payment. Reload the page and try again.'),
            ArPaymentResult::REFUSAL_PAYMENT_NOT_ALLOCATABLE => __('This payment cannot be allocated. It may be voided already.'),
            ArPaymentResult::REFUSAL_INVOICE_NOT_ALLOCATABLE => __('Pick a live invoice of this company.'),
            ArPaymentResult::REFUSAL_EXCEEDS_INVOICE_BALANCE => __('An allocation cannot be more than the invoice balance.'),
            ArPaymentResult::REFUSAL_EXCEEDS_UNALLOCATED => __('The allocations cannot be more than the unallocated amount.'),
            ArPaymentResult::REFUSAL_ALREADY_REVERSED => __('This allocation is already reversed.'),
            ArPaymentResult::REFUSAL_REASON_REQUIRED => __('Enter a reason for the reversal.'),
            ArPaymentResult::REFUSAL_PAYMENT_HAS_ALLOCATIONS => __('Reverse this payment\'s allocations before voiding it.'),
            ArPaymentResult::REFUSAL_ALREADY_VOID => __('This payment is already void.'),
            default => __('This action could not be completed. Reload the page and try again.'),
        };
    }
}
