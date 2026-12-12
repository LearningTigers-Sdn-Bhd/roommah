<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Actions\Payments\PaymentResult;

/**
 * Maps payment and refund refusal codes to actionable messages and form field keys.
 */
final class PaymentRefusals
{
    public function message(string $code, ?string $fallback = null): string
    {
        return match ($code) {
            PaymentResult::REFUSAL_NO_BUSINESS_DATE => __('No open business date is available. Open a business date before recording payments.'),
            PaymentResult::REFUSAL_FOLIO_NOT_OPEN => __('This folio is not open. Reopen the folio before recording or refunding payments.'),
            PaymentResult::REFUSAL_DEPOSIT_ON_UNIT_ONLY => __('A security deposit stays on the unit\'s own folio. Record it on the unit folio.'),
            PaymentResult::REFUSAL_PURPOSE_NOT_OFFERED => __('This payment purpose is not allowed on the selected folio.'),
            PaymentResult::REFUSAL_ADVANCE_ON_MASTER => __('An advance for this room goes on the Master folio, because the Master folio pays the room charges.'),
            PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE => __('This payment method is inactive or not available for this property.'),
            PaymentResult::REFUSAL_AMOUNT_INVALID => __('Enter a valid positive amount with at most two decimal places.'),
            PaymentResult::REFUSAL_REFERENCE_REQUIRED => __('Enter a payment reference for this payment method.'),
            PaymentResult::REFUSAL_SERVICE_DATE_INVALID => __('The service date is outside the allowed stay and business-date range.'),
            PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE => __('The received date cannot be after the current business date.'),
            PaymentResult::REFUSAL_PAYMENT_NOT_FOUND => __('The requested payment or submission reference does not belong to this reservation.'),
            PaymentResult::REFUSAL_NOT_REFUNDABLE => __('Only completed payments can be refunded.'),
            PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT => __('The refund amount exceeds the remaining refundable amount on this payment.'),
            PaymentResult::REFUSAL_OTHER_METHOD_NOT_ALLOWED => __('You can only refund to the original method. Ask a manager to use another one.'),
            PaymentResult::REFUSAL_REASON_REQUIRED => __('Add a reason for refunding to another method.'),
            PaymentResult::REFUSAL_REFUND_METHOD_MISMATCH => __('Only a cash payment can be refunded in cash. Refund it to the original method, or to another non-cash method.'),
            PaymentResult::REFUSAL_VOID_HAS_REFUND => __('This payment already has a refund, so it cannot be voided.'),
            PaymentResult::REFUSAL_VOID_NOT_SAME_DAY => __('This payment was taken on an earlier day. Refund it instead of voiding it.'),
            PaymentResult::REFUSAL_ONLINE_REFUND_ONLY => __('Online payments must be refunded through the online payment gateway.'),
            PaymentResult::REFUSAL_CREDIT_NOT_REFUNDABLE => __('This folio has no credit that can be refunded.'),
            'nationality_required' => __('Set the guest nationality before calculating foreign-guest taxes on the surcharge.'),
            default => $fallback ?? __('This payment operation could not be completed. Review the folio and try again.'),
        };
    }

    /**
     * @return array<string, string>
     */
    public function errors(string $code, ?string $fallback = null): array
    {
        $field = match ($code) {
            PaymentResult::REFUSAL_METHOD_NOT_AVAILABLE,
            PaymentResult::REFUSAL_OTHER_METHOD_NOT_ALLOWED,
            PaymentResult::REFUSAL_REFUND_METHOD_MISMATCH => 'payment_method_id',
            PaymentResult::REFUSAL_AMOUNT_INVALID,
            PaymentResult::REFUSAL_REFUND_EXCEEDS_PAYMENT,
            PaymentResult::REFUSAL_CREDIT_NOT_REFUNDABLE => 'amount',
            PaymentResult::REFUSAL_REFERENCE_REQUIRED => 'reference',
            PaymentResult::REFUSAL_RECEIVED_ON_IN_FUTURE => 'received_on',
            PaymentResult::REFUSAL_REASON_REQUIRED => 'reason',
            PaymentResult::REFUSAL_SERVICE_DATE_INVALID => 'service_date',
            default => 'payment',
        };

        return [$field => $this->message($code, $fallback)];
    }
}
