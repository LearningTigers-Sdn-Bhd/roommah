<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Models\Reservations\ReservationUnit;

/**
 * Result of a front-desk stay transition Action: the updated unit or an actionable refusal code.
 */
final readonly class UnitStayResult
{
    public const string REFUSAL_INVALID_STATUS = 'invalid_status';

    public const string REFUSAL_NO_BUSINESS_DATE = 'no_business_date';

    public const string REFUSAL_ARRIVAL_NOT_REACHED = 'arrival_not_reached';

    public const string REFUSAL_STAY_ENDED = 'stay_ended';

    public const string REFUSAL_ARRIVED_AT_IN_FUTURE = 'arrived_at_in_future';

    public const string REFUSAL_NO_ROOM_ASSIGNED = 'no_room_assigned';

    public const string REFUSAL_CARD_MISSING = 'card_missing';

    public const string REFUSAL_NATIONALITY_REQUIRED = 'nationality_required';

    public const string REFUSAL_CREDIT_LIMIT_EXCEEDED = 'credit_limit_exceeded';

    public const string REFUSAL_BEFORE_DEPARTURE_DATE = 'before_departure_date';

    public const string REFUSAL_BALANCE_NOT_SETTLED = 'balance_not_settled';

    public const string REFUSAL_RECEIVES_SCHEDULED_CHARGES = 'folio_receives_scheduled_charges';

    public const string REFUSAL_REASON_REQUIRED = 'reason_required';

    public const string REFUSAL_FEE_CHANGED = 'fee_changed';

    public const string REFUSAL_DAMAGE_NOT_ALLOWED = 'damage_not_allowed';

    public const string REFUSAL_DAMAGE_PRICE_FIXED = 'damage_price_fixed';

    public const string REFUSAL_POLICY_NOT_FOUND = 'policy_not_found';

    public const string REFUSAL_CHARGE_NOT_FOUND = 'charge_not_found';

    public const string REFUSAL_NOT_AVAILABLE = 'not_available';

    public const string REFUSAL_INVALID_STAY = 'invalid_stay';

    public const string REFUSAL_DATES_UNCHANGED = 'dates_unchanged';

    public const string REFUSAL_ARRIVAL_LOCKED = 'arrival_locked';

    public const string REFUSAL_ARRIVAL_IN_PAST = 'arrival_in_past';

    public const string REFUSAL_DEPARTURE_IN_PAST = 'departure_in_past';

    public const string REFUSAL_ENDED_BEFORE_TODAY = 'ended_before_today';

    public const string REFUSAL_DAY_USE_UNIT = 'day_use_unit';

    public const string REFUSAL_NOT_SAME_DAY = 'not_same_day';

    public const string REFUSAL_PAST_MIDNIGHT = 'past_midnight';

    public const string REFUSAL_BED_UNIT = 'bed_unit';

    public const string REFUSAL_START_TIME_INVALID = 'start_time_invalid';

    public const string REFUSAL_HOURS_INVALID = 'hours_invalid';

    public const string REFUSAL_AMOUNT_REQUIRED = 'amount_required';

    public const string REFUSAL_RESTRICTED = 'restricted';

    public const string REFUSAL_NOT_AN_EXTENSION = 'not_an_extension';

    public const string REFUSAL_NOT_SHORTER = 'not_shorter';

    public const string REFUSAL_NOT_EARLY = 'not_early';

    public const string REFUSAL_NOT_DEPARTURE_DATE = 'not_departure_date';

    public const string REFUSAL_ARRIVED_TODAY = 'arrived_today';

    public const string REFUSAL_NIGHT_AUDIT_PENDING = 'night_audit_pending';

    public const string REFUSAL_NOT_OVERDUE = 'not_overdue';

    public const string REFUSAL_LEFT_YESTERDAY_UNAVAILABLE = 'left_yesterday_unavailable';

    public const string REFUSAL_UNDO_TOO_LATE = 'undo_too_late';

    public const string REFUSAL_NIGHT_POSTED = 'night_posted';

    public const string REFUSAL_ROOM_TAKEN = 'room_taken';

    public const string REFUSAL_TIME_NOT_LATER = 'time_not_later';

    public const string REFUSAL_ROOM_NOT_FREE = 'room_not_free';

    public const string REFUSAL_AMOUNT_CHANGED = 'amount_changed';

    public const string REFUSAL_FOLIO_LOCKED = 'folio_locked';

    public const string REFUSAL_RATE_PLAN_NOT_LINKED = 'rate_plan_not_linked';

    /**
     * @param  list<string>  $rooms
     */
    private function __construct(
        public ?ReservationUnit $unit,
        public ?string $refusal,
        public array $rooms = [],
        public ?string $fee = null,
    ) {}

    public static function done(ReservationUnit $unit, ?string $fee = null): self
    {
        return new self($unit, null, [], $fee);
    }

    /**
     * @param  list<string>  $rooms
     */
    public static function refused(string $refusal, array $rooms = []): self
    {
        return new self(null, $refusal, $rooms);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
