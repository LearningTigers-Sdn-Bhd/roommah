<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Services\Folio\FolioRefusals;
use App\Services\Payments\PaymentRefusals;
use App\Services\Reservations\ReservationRefusals;

/**
 * Maps front-desk refusal codes to actionable user-facing messages and field keys.
 */
final class FrontDeskRefusals
{
    public function __construct(
        private ReservationRefusals $reservationRefusals,
        private FolioRefusals $folioRefusals,
        private PaymentRefusals $paymentRefusals,
    ) {}

    /**
     * @param  list<string>  $rooms
     */
    public function message(string $code, array $rooms = [], bool $canOverrideCard = false): string
    {
        return match ($code) {
            UnitStayResult::REFUSAL_INVALID_STATUS => __('This unit is not in a status that allows this action.'),
            UnitStayResult::REFUSAL_NO_BUSINESS_DATE => __('No open business date is available. Open a business date first.'),
            UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED => __('The arrival date has not been reached yet. Change the stay dates to check in early.'),
            UnitStayResult::REFUSAL_STAY_ENDED => __('This stay has already ended for the current business date.'),
            UnitStayResult::REFUSAL_ARRIVED_AT_IN_FUTURE => __('The arrival time cannot be in the future. Enter an earlier time.'),
            UnitStayResult::REFUSAL_NO_ROOM_ASSIGNED => __('Assign a room or bed for tonight before checking this unit in.'),
            UnitStayResult::REFUSAL_CARD_MISSING => $canOverrideCard
                ? __('A signed registration card is missing. Collect the card or confirm check-in without a card.')
                : __('A signed registration card is required before check-in.'),
            UnitStayResult::REFUSAL_NATIONALITY_REQUIRED => __('Guest nationality is required for a foreign-guest tax. Set the guest nationality and try again.'),
            UnitStayResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => __('The company has exceeded its credit limit. Provide an authorized override reason or settle upfront.'),
            UnitStayResult::REFUSAL_BEFORE_DEPARTURE_DATE => __('This stay departs on a later date. Use early check-out instead.'),
            UnitStayResult::REFUSAL_BALANCE_NOT_SETTLED => $rooms !== []
                ? __('The unit folio is not settled. It holds :details. Collect it, or move those charges first.', ['details' => implode(', ', $rooms)])
                : __('The unit folio is not settled. Collect the balance or refund credit before checking out.'),
            UnitStayResult::REFUSAL_RECEIVES_SCHEDULED_CHARGES => $rooms !== []
                ? __(':rooms still charge scheduled nights to this folio. Route them elsewhere first.', ['rooms' => implode(', ', $rooms)])
                : __('Another live unit still routes scheduled charges to this folio. Change its routing first.'),
            UnitStayResult::REFUSAL_REASON_REQUIRED => __('Enter a reason before continuing.'),
            UnitStayResult::REFUSAL_FEE_CHANGED => __('The policy fee changed since preview. Refresh and review the fee again.'),
            UnitStayResult::REFUSAL_AMOUNT_CHANGED => __('The amount changed since preview. Refresh and confirm the updated amount.'),
            UnitStayResult::REFUSAL_UNDO_TOO_LATE => __('It is too late to undo this action because the business date has moved on.'),
            UnitStayResult::REFUSAL_NIGHT_POSTED => __('Check-in cannot be undone because a night or day-use block has already been posted.'),
            UnitStayResult::REFUSAL_ROOM_TAKEN => __('The room or bed is no longer free. Undo check-out cannot restore the stay.'),
            UnitStayResult::REFUSAL_FOLIO_LOCKED => __('A closed folio is locked and cannot be reopened.'),
            UnitStayResult::REFUSAL_ARRIVED_TODAY => __('This unit arrived today, so there is no night to shorten. Use check-out as day use or undo check-in.'),
            UnitStayResult::REFUSAL_NOT_EARLY => __('This unit is not departing early. Use standard check-out instead.'),
            UnitStayResult::REFUSAL_NIGHT_AUDIT_PENDING => __('The night audit is overdue. Run the night audit before completing this action.'),
            UnitStayResult::REFUSAL_LEFT_YESTERDAY_UNAVAILABLE => __('Marking the guest as having left yesterday is not available for this stay.'),
            UnitStayResult::REFUSAL_NOT_OVERDUE => __('This stay is not overdue for departure.'),
            UnitStayResult::REFUSAL_NOT_SAME_DAY => __('Check-out as day use applies only to overnight units arriving today.'),
            UnitStayResult::REFUSAL_PAST_MIDNIGHT => __('The guest stayed past midnight. Use normal or early check-out instead.'),
            UnitStayResult::REFUSAL_BED_UNIT => __('Bed units cannot be checked out as day use.'),
            UnitStayResult::REFUSAL_DAY_USE_UNIT => __('This action is not available for day-use units.'),
            UnitStayResult::REFUSAL_START_TIME_INVALID => __('Start time must be before 23:00 on the business date.'),
            UnitStayResult::REFUSAL_HOURS_INVALID => __('End time must be after start time on the business date.'),
            UnitStayResult::REFUSAL_AMOUNT_REQUIRED => __('Enter a day-use amount (0.00 or higher).'),
            UnitStayResult::REFUSAL_RATE_PLAN_NOT_LINKED => __('The selected day-use rate plan is not active for this room type.'),
            UnitStayResult::REFUSAL_TIME_NOT_LATER => __('The new departure time must be later than the current time and before midnight.'),
            UnitStayResult::REFUSAL_NOT_DEPARTURE_DATE => __('Late check-out is only available on the unit departure date.'),
            UnitStayResult::REFUSAL_ROOM_NOT_FREE => __('The room or bed is not free for the requested time or dates.'),
            UnitStayResult::REFUSAL_ARRIVAL_LOCKED => __('Arrival date cannot be changed once the unit is checked in.'),
            UnitStayResult::REFUSAL_ARRIVAL_IN_PAST => __('The new arrival date is too far in the past.'),
            UnitStayResult::REFUSAL_DEPARTURE_IN_PAST => __('The new departure date cannot be in the past.'),
            UnitStayResult::REFUSAL_ENDED_BEFORE_TODAY => __('This stay ended before the current business date.'),
            UnitStayResult::REFUSAL_DATES_UNCHANGED => __('Choose different dates before saving.'),
            UnitStayResult::REFUSAL_NOT_AN_EXTENSION => __('The new departure date must be after the current departure date.'),
            UnitStayResult::REFUSAL_NOT_SHORTER => __('The new departure date must be before the current departure date.'),
            UnitStayResult::REFUSAL_NOT_AVAILABLE => __('Inventory is no longer available for the requested dates.'),
            UnitStayResult::REFUSAL_RESTRICTED => __('A rate restriction blocks this stay change.'),
            UnitStayResult::REFUSAL_POLICY_NOT_FOUND => __('No active room revenue policy is configured for this action.'),
            UnitStayResult::REFUSAL_CHARGE_NOT_FOUND => __('The required system transaction code is missing.'),
            default => $this->fallbackMessage($code),
        };
    }

    /**
     * @param  list<string>  $rooms
     * @return array<string, string>
     */
    public function unitErrors(string $code, array $rooms = [], bool $canOverrideCard = false): array
    {
        $field = match ($code) {
            UnitStayResult::REFUSAL_NATIONALITY_REQUIRED => 'nationality_code',
            UnitStayResult::REFUSAL_ARRIVED_AT_IN_FUTURE => 'arrived_at',
            UnitStayResult::REFUSAL_REASON_REQUIRED => 'reason',
            UnitStayResult::REFUSAL_CREDIT_LIMIT_EXCEEDED => 'credit_override_reason',
            UnitStayResult::REFUSAL_CARD_MISSING => 'without_card',
            UnitStayResult::REFUSAL_AMOUNT_REQUIRED => 'amount',
            UnitStayResult::REFUSAL_START_TIME_INVALID => 'start',
            UnitStayResult::REFUSAL_HOURS_INVALID => 'end',
            UnitStayResult::REFUSAL_TIME_NOT_LATER => 'new_time',
            UnitStayResult::REFUSAL_RATE_PLAN_NOT_LINKED => 'rate_plan_id',
            default => 'front_desk',
        };

        return [$field => $this->message($code, $rooms, $canOverrideCard)];
    }

    private function fallbackMessage(string $code): string
    {
        $payment = $this->paymentRefusals->message($code);

        if ($payment !== '') {
            return $payment;
        }

        $folio = $this->folioRefusals->message($code);

        if ($folio !== '') {
            return $folio;
        }

        return $this->reservationRefusals->message($code);
    }
}
