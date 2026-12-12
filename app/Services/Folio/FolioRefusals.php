<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Actions\Folio\PostingResult;

/**
 * Maps folio action refusal codes to actionable user messages and form field keys.
 */
final class FolioRefusals
{
    public function message(string $code, ?string $fallback = null): string
    {
        return match ($code) {
            PostingResult::REFUSAL_NO_BUSINESS_DATE => __('No open business date is available. Open a business date before posting.'),
            PostingResult::REFUSAL_UNIT_NOT_POSTABLE => __('Charges can only be posted to a checked-in or checked-out unit.'),
            PostingResult::REFUSAL_CHARGE_NOT_FOUND => __('The selected charge item or folio is not available for this property.'),
            PostingResult::REFUSAL_QUANTITY_INVALID => __('Quantity must be between 1 and 999.'),
            PostingResult::REFUSAL_AMOUNT_INVALID => __('Enter a valid positive amount within the allowed limit.'),
            PostingResult::REFUSAL_IDEMPOTENCY_KEY_INVALID => __('Invalid submission reference. Reload the page and try again.'),
            PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED => __('This item does not allow overriding its default amount.'),
            PostingResult::REFUSAL_UNIT_NOT_ON_FOLIO => __('The selected unit does not belong to this unit folio.'),
            PostingResult::REFUSAL_FOLIO_NOT_OPEN => __('This folio is not open. Reopen the folio before making changes.'),
            PostingResult::REFUSAL_LINE_IS_CHILD => __('Child lines cannot be reversed directly. Reverse the parent charge instead.'),
            PostingResult::REFUSAL_ALREADY_REVERSED => __('This line has already been reversed.'),
            PostingResult::REFUSAL_LINE_IS_REVERSAL => __('A reversal line cannot be reversed again.'),
            PostingResult::REFUSAL_PAYMENT_LINE => __('Payment lines must be refunded or voided through payment actions.'),
            PostingResult::REFUSAL_SERVICE_DATE_INVALID => __('The service date is outside the allowed stay and business-date range.'),
            PostingResult::REFUSAL_TAX_NOT_AVAILABLE => __('One or more selected taxes are not available for this property.'),
            PostingResult::REFUSAL_TAX_ALREADY_ON_LINE => __('One or more selected taxes are already applied to this charge.'),
            PostingResult::REFUSAL_TAX_NOT_ON_LINE => __('One or more selected tax lines do not belong to this charge.'),
            PostingResult::REFUSAL_TAX_INCLUSIVE => __('Inclusive taxes cannot be added directly to a posted charge without changing its net amount.'),
            PostingResult::REFUSAL_NET_AMOUNT_CHANGED => __('Recalculating taxes would change the charge net amount. Edit or reverse and repost the charge instead.'),
            PostingResult::REFUSAL_TAX_UNCHANGED => __('The calculated taxes already match the live tax lines on this charge.'),
            PostingResult::REFUSAL_TRANSFER_INVALID => __('Select valid live charges from another open folio of the same reservation.'),
            PostingResult::REFUSAL_DIFFERENT_RESERVATION => __('All folios in a move, split, or credit transfer must belong to the same reservation.'),
            PostingResult::REFUSAL_TOO_MANY_LINES => __('You can move at most 200 charge lines in one request.'),
            PostingResult::REFUSAL_SPLIT_INVALID => __('Split a charge into between 2 and 20 valid positive parts on open folios.'),
            PostingResult::REFUSAL_SPLIT_TOTAL_MISMATCH => __('The split amounts must add up to the original charge amount.'),
            PostingResult::REFUSAL_CREDIT_MOVE_EMPTY => __('Choose at least one target folio to receive the credit.'),
            PostingResult::REFUSAL_CREDIT_MOVE_AMOUNT_INVALID => __('Enter a valid positive amount for each credit move.'),
            PostingResult::REFUSAL_CREDIT_MOVE_ABOVE_CREDIT => __('The total credit moved cannot exceed the source folio\'s credit.'),
            PostingResult::REFUSAL_CREDIT_MOVE_ABOVE_OWED => __('A target folio cannot receive more credit than it currently owes.'),
            PostingResult::REFUSAL_NOT_A_CREDIT_MOVE => __('This line is not an active credit move.'),
            PostingResult::REFUSAL_DISCOUNT_NOT_FOUND => __('The selected discount is inactive or not available for this property.'),
            PostingResult::REFUSAL_NOTHING_ELIGIBLE => __('No open eligible charges are available for this discount.'),
            PostingResult::REFUSAL_AMOUNT_REQUIRED => __('Enter a discount amount before applying.'),
            PostingResult::REFUSAL_QUOTE_CHANGED => __('Folio charges changed since the quote was calculated. Review the discount again.'),
            PostingResult::REFUSAL_NOT_A_DISCOUNT => __('Only an active discount line can be removed.'),
            PostingResult::REFUSAL_NIGHT_LINE => __('Use Change price to correct a room night.'),
            'nothing_changed' => __('Change a charge field or tax before saving.'),
            'edit_invalid' => $fallback ?? __('Enter a description up to 120 characters.'),
            PostingResult::REFUSAL_LINE_HAS_DISCOUNT => __('Remove the discount on this charge before editing, splitting, or changing its tax.'),
            PostingResult::REFUSAL_LINE_NOT_TRANSFERABLE => __('Only live charge lines can be modified or moved.'),
            PostingResult::REFUSAL_MISSING_PRICING_CONFIG => $fallback ?? __('Configure property pricing and currency settings before posting.'),
            PostingResult::REFUSAL_MISSING_TRANSACTION_CODE => $fallback ?? __('Configure the required system transaction code before posting.'),
            'nationality_required' => __('Set the guest nationality before calculating foreign-guest taxes.'),
            default => $fallback ?? __('This folio action could not be completed. Review the folio state and try again.'),
        };
    }

    /**
     * @return array<string, string>
     */
    public function errors(string $code, ?string $fallback = null): array
    {
        $field = match ($code) {
            PostingResult::REFUSAL_CHARGE_NOT_FOUND => 'charge_item_id',
            PostingResult::REFUSAL_QUANTITY_INVALID => 'quantity',
            PostingResult::REFUSAL_AMOUNT_INVALID,
            PostingResult::REFUSAL_AMOUNT_REQUIRED,
            PostingResult::REFUSAL_AMOUNT_OVERRIDE_NOT_ALLOWED => 'amount',
            PostingResult::REFUSAL_UNIT_NOT_POSTABLE,
            PostingResult::REFUSAL_UNIT_NOT_ON_FOLIO => 'reservation_unit_id',
            PostingResult::REFUSAL_SERVICE_DATE_INVALID => 'service_date',
            PostingResult::REFUSAL_DISCOUNT_NOT_FOUND => 'discount_id',
            PostingResult::REFUSAL_QUOTE_CHANGED => 'fingerprint',
            default => 'folio',
        };

        return [$field => $this->message($code, $fallback)];
    }
}
