<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Data\FrontDesk\GroupCheckOutResult;

/**
 * Maps GroupCheckOutResult refusals to actionable field-scoped validation error messages.
 */
final class GroupCheckOutRefusals
{
    /**
     * @return array<string, string>
     */
    public function errors(GroupCheckOutResult $result): array
    {
        $key = $result->refusedUnitId !== null ? 'units.'.$result->refusedUnitId : 'group';

        return [$key => $this->message($result)];
    }

    public function message(GroupCheckOutResult $result): string
    {
        return match ($result->refusal) {
            GroupCheckOutResult::REFUSAL_NO_BUSINESS_DATE => (string) __('This property has no open business date yet. Open the business date first.'),
            GroupCheckOutResult::REFUSAL_NOTHING_SELECTED => (string) __('Select at least one room to check out or settle.'),
            GroupCheckOutResult::REFUSAL_DUPLICATE_UNIT => (string) __('Each room may only be submitted once.'),
            GroupCheckOutResult::REFUSAL_UNIT_NOT_IN_RESERVATION => (string) __('One of the selected rooms does not belong to this reservation.'),
            GroupCheckOutResult::REFUSAL_ROW_NOT_ELIGIBLE => $result->detail ?? (string) __('This room cannot be checked out or settled in group check-out.'),
            GroupCheckOutResult::REFUSAL_INCOMPATIBLE_CHOICES => $result->detail ?? (string) __('Choose only one settlement action per room.'),
            GroupCheckOutResult::REFUSAL_UNAUTHORIZED => (string) __('You do not have permission to perform this settlement action.'),
            GroupCheckOutResult::REFUSAL_NO_OPEN_MASTER => (string) __('There is no open Master folio to move charges to.'),
            GroupCheckOutResult::REFUSAL_WRONG_PAYER => (string) __('The selected paying room must be one of the rooms being collected in this group payment.'),
            GroupCheckOutResult::REFUSAL_STALE_AMOUNT => (string) __('The balance changed since the preview was loaded. Review the updated totals and try again.'),
            GroupCheckOutResult::REFUSAL_REFERENCE_REQUIRED => (string) __('Enter a payment reference for this payment method.'),
            GroupCheckOutResult::REFUSAL_PAYMENT_METHOD_INVALID => (string) __('Select an active payment method for this property.'),
            GroupCheckOutResult::REFUSAL_IDEMPOTENCY_CONFLICT => (string) __('This submission key was already used for a different operation. Refresh and try again.'),
            GroupCheckOutResult::REFUSAL_FOLIO_CLOSED => (string) __('This room’s folio is closed. Reopen it before settling.'),
            GroupCheckOutResult::REFUSAL_CITY_LEDGER_DEFERRED => (string) __('City ledger settlement is not yet available.'),
            default => $result->detail ?? (string) __('Group check-out could not be completed. Review each room and try again.'),
        };
    }
}
