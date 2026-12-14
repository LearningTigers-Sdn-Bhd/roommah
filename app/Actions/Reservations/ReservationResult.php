<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Support\Refusable;
use Carbon\CarbonInterface;

final readonly class ReservationResult implements Refusable
{
    public const string REFUSAL_UNITS_REQUIRED = 'units_required';

    public const string REFUSAL_BOOKER_NOT_FOUND = 'booker_not_found';

    public const string REFUSAL_BOOKING_SOURCE_NOT_AVAILABLE = 'booking_source_not_available';

    public const string REFUSAL_COMPANY_NOT_AVAILABLE = 'company_not_available';

    public const string REFUSAL_SALES_PERSON_NOT_AVAILABLE = 'sales_person_not_available';

    public const string REFUSAL_MARKET_SEGMENT_NOT_AVAILABLE = 'market_segment_not_available';

    public const string REFUSAL_RESERVATION_CLOSED = 'reservation_closed';

    public const string REFUSAL_ROOM_TYPE_NOT_FOUND = 'room_type_not_found';

    public const string REFUSAL_RATE_PLAN_NOT_LINKED = 'rate_plan_not_linked';

    public const string REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY = 'rate_plan_not_linked_to_company';

    public const string REFUSAL_COMPANY_PLAN_CONFLICT = 'company_plan_conflict';

    public const string REFUSAL_CREDIT_LIMIT_EXCEEDED = 'credit_limit_exceeded';

    public const string REFUSAL_CREDIT_OVERRIDE_NOT_ALLOWED = 'credit_override_not_allowed';

    public const string REFUSAL_CREDIT_OVERRIDE_REASON_REQUIRED = 'credit_override_reason_required';

    public const string REFUSAL_ROOMS_BELOW_MIN = 'rooms_below_min';

    public const string REFUSAL_ROOMS_ABOVE_MAX = 'rooms_above_max';

    public const string REFUSAL_INVALID_STAY = 'invalid_stay';

    public const string REFUSAL_ARRIVAL_IN_PAST = 'arrival_in_past';

    public const string REFUSAL_ADULTS_REQUIRED = 'adults_required';

    public const string REFUSAL_CHILD_AGE_INVALID = 'child_age_invalid';

    public const string REFUSAL_DISCOUNT_NOT_ALLOWED = 'discount_not_allowed';

    public const string REFUSAL_RESTRICTED = 'restricted';

    public const string REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED = 'restriction_override_not_allowed';

    public const string REFUSAL_NOT_AVAILABLE = 'not_available';

    public const string REFUSAL_OVERRIDE_INVALID = 'override_invalid';

    public const string REFUSAL_OVERRIDE_REASON_REQUIRED = 'override_reason_required';

    public const string REFUSAL_PRICE_OVERRIDE_NOT_ALLOWED = 'price_override_not_allowed';

    public const string REFUSAL_AMOUNT_REQUIRED = 'amount_required';

    public const string REFUSAL_STAY_TYPES_MIXED = 'stay_types_mixed';

    public const string REFUSAL_STAY_TYPE_MISMATCH = 'stay_type_mismatch';

    public const string REFUSAL_DAY_USE_NOT_FOR_CHANNEL = 'day_use_not_for_channel';

    public const string REFUSAL_OUTSIDE_SOLD_BETWEEN = 'outside_sold_between';

    public const string REFUSAL_START_TIME_INVALID = 'start_time_invalid';

    public const string REFUSAL_ROOM_REQUIRED = 'room_required';

    public const string REFUSAL_WHOLE_ROOM_NOT_FOUND = 'whole_room_not_found';

    public const string REFUSAL_WHOLE_ROOM_NOT_FREE = 'whole_room_not_free';

    public const string REFUSAL_OCCUPANCY_EXCEEDED = 'occupancy_exceeded';

    /**
     * @param  list<int>  $unitsWithPostedRoomLines
     */
    private function __construct(
        public ?Reservation $reservation,
        public ?string $refusal,
        public ?int $lineIndex = null,
        public ?CarbonInterface $date = null,
        public array $unitsWithPostedRoomLines = [],
        public ?ReservationUnit $unit = null,
    ) {}

    /**
     * @param  list<int>  $unitsWithPostedRoomLines
     */
    public static function created(
        Reservation $reservation,
        array $unitsWithPostedRoomLines = [],
        ?ReservationUnit $unit = null,
    ): self {
        return new self($reservation, null, null, null, $unitsWithPostedRoomLines, $unit);
    }

    public static function refused(string $code, ?int $lineIndex = null, ?CarbonInterface $date = null): self
    {
        return new self(null, $code, $lineIndex, $date);
    }

    public function isRefused(): bool
    {
        return $this->refusal !== null;
    }
}
