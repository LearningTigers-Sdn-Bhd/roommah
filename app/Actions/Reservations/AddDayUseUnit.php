<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Availability\ClaimInventory;
use App\Data\Reservations\NewUnitData;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Enums\Staff\PermissionEnum;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\DayUseOffers;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Money\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Adds one day-use unit under ClaimInventory::dayUse() and room row locks, checking overnight and day-use overlaps.
 */
final class AddDayUseUnit
{
    public function __construct(
        private ClaimInventory $claimInventory,
        private RestrictionCheck $restrictionCheck,
        private DayUseOffers $offers,
        private RateQuoteService $rateQuoteService,
        private UnitNightPricer $pricer,
        private SyncReservationStatus $syncReservationStatus,
        private SyncRoutingRules $syncRoutingRules,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private AddUnitAddOn $addUnitAddOn,
    ) {}

    public function __invoke(
        ?User $actor,
        Reservation $reservation,
        NewUnitData $data,
        RoomType $roomType,
        RatePlan $ratePlan,
        int $lineIndex,
    ): ReservationResult {
        $refuse = static fn (string $code, mixed $date = null): ReservationResult => ReservationResult::refused($code, $lineIndex, $date);

        if ($roomType->sell_unit !== SellUnit::Room) {
            return $refuse(ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND);
        }

        $enteredPrice = $ratePlan->pricing_basis !== PricingBasis::DayUse;

        if ($enteredPrice && (! in_array($ratePlan->pricing_basis, [PricingBasis::PerRoom, PricingBasis::PerGuest], true) || $ratePlan->archived_at !== null)) {
            return $refuse(RateQuote::REFUSAL_PLAN_NOT_DAY_USE);
        }

        $date = $data->arrivalDate->startOfDay();

        if (! $data->departureDate->startOfDay()->equalTo($date)) {
            return $refuse(ReservationResult::REFUSAL_INVALID_STAY);
        }

        $property = $reservation->property;
        $today = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

        if ($date->lt($today)) {
            return $refuse(ReservationResult::REFUSAL_ARRIVAL_IN_PAST);
        }

        if ($data->adults < 1) {
            return $refuse(ReservationResult::REFUSAL_ADULTS_REQUIRED);
        }

        if ($data->adults > $roomType->max_adults || count($data->childAges) > $roomType->max_children) {
            return $refuse(ReservationResult::REFUSAL_OCCUPANCY_EXCEEDED);
        }

        if (array_any($data->childAges, static fn (int $age): bool => $age < 0 || $age > 17)) {
            return $refuse(ReservationResult::REFUSAL_CHILD_AGE_INVALID);
        }

        if ($data->discountId !== null) {
            return $refuse(ReservationResult::REFUSAL_DISCOUNT_NOT_ALLOWED);
        }

        if ($data->overrideTotal !== null && preg_match('/^\d+(\.\d{1,2})?$/', $data->overrideTotal) !== 1) {
            return $refuse(ReservationResult::REFUSAL_OVERRIDE_INVALID);
        }

        if ($enteredPrice && $data->overrideTotal === null) {
            return $refuse(ReservationResult::REFUSAL_AMOUNT_REQUIRED);
        }

        if (! $enteredPrice && $data->overrideTotal !== null) {
            if (! $this->pricer->hasPermission($actor, $reservation->property_id, PermissionEnum::ReservationsChangePrice)) {
                return $refuse(ReservationResult::REFUSAL_PRICE_OVERRIDE_NOT_ALLOWED);
            }

            if (trim((string) $data->overrideReason) === '') {
                return $refuse(ReservationResult::REFUSAL_OVERRIDE_REASON_REQUIRED);
            }
        }

        if ($data->startTime === null || $data->hours === null) {
            return $refuse($data->startTime === null ? ReservationResult::REFUSAL_START_TIME_INVALID : RateQuote::REFUSAL_HOURS_NOT_SOLD);
        }

        $blockRefusal = $enteredPrice
            ? $this->offers->enteredRefusal($data->startTime, $data->hours)
            : $this->offers->refusal($ratePlan, $data->startTime, $data->hours, $date);

        if ($blockRefusal !== null) {
            return $refuse($blockRefusal);
        }

        if ($data->roomId === null) {
            return $refuse(ReservationResult::REFUSAL_ROOM_REQUIRED);
        }

        $startsAt = DayUseOffers::time(DayUseOffers::minutes($data->startTime));
        $endsAt = (string) DayUseOffers::endsAt($startsAt, $data->hours);

        try {
            return $this->claimInventory->dayUse(
                $roomType,
                $data->roomId,
                $date,
                $startsAt,
                $endsAt,
                function (RoomType $lockedRoomType) use ($actor, $reservation, $ratePlan, $data, $date, $startsAt, $endsAt, $enteredPrice, $lineIndex, $refuse): ReservationResult {
                    $room = Room::query()
                        ->where('property_id', $reservation->property_id)
                        ->where('room_type_id', $lockedRoomType->id)
                        ->active()
                        ->lockForUpdate()
                        ->find($data->roomId);

                    if ($room === null) {
                        return $refuse(AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
                    }

                    $violations = $enteredPrice ? [] : $this->restrictionCheck->dayUseViolations($reservation->property_id, $ratePlan->id, $lockedRoomType->id, $date);
                    $restrictionOverride = null;

                    if ($violations !== []) {
                        $reason = trim((string) $data->restrictionOverrideReason);

                        if ($reason === '') {
                            return $refuse(ReservationResult::REFUSAL_RESTRICTED, $date);
                        }

                        if (! $this->pricer->hasPermission($actor, $reservation->property_id, PermissionEnum::RatesOverrideRestrictions)) {
                            return $refuse(ReservationResult::REFUSAL_RESTRICTION_OVERRIDE_NOT_ALLOWED);
                        }

                        $restrictionOverride = ['reason' => $reason, 'violations' => $violations];
                    }

                    if ($enteredPrice) {
                        $quotedAmount = null;
                        $currency = $reservation->property->settings->currency;
                    } else {
                        $quote = $this->rateQuoteService->quoteDayUse(
                            $lockedRoomType,
                            $ratePlan,
                            $date,
                            $data->hours,
                            ignoreStopSell: $restrictionOverride !== null,
                            ignoreHoursLimit: $this->offers->isLate($reservation->property, $date, $startsAt),
                        );

                        if ($quote->isRefused()) {
                            return $refuse((string) $quote->refusal, $quote->refusalDate);
                        }

                        $quotedAmount = $quote->amount;
                        $currency = $quote->amount->getCurrency()->getCurrencyCode();
                    }

                    $overrideTotal = $data->overrideTotal === null ? null : Money::of($data->overrideTotal, $currency);
                    $finalAmount = $overrideTotal ?? $quotedAmount;

                    /** @var ReservationUnit $unit */
                    $unit = $reservation->units()->make([
                        'room_type_id' => $lockedRoomType->id,
                        'rate_plan_id' => $ratePlan->id,
                        'arrival_date' => $date,
                        'departure_date' => $date,
                        'arrival_time' => $startsAt,
                        'departure_time' => $endsAt,
                        'adults' => $data->adults,
                        'children' => count($data->childAges),
                        'late_arrival_expected' => $data->lateArrivalExpected,
                    ]);
                    $unit->forceFill([
                        'property_id' => $reservation->property_id,
                        'status' => UnitStatus::Confirmed,
                        'stay_type' => StayType::DayUse,
                    ])->save();

                    try {
                        DB::transaction(static fn () => $unit->dayUse()->create([
                            'date' => $date->toDateString(),
                            'room_id' => $room->id,
                            'starts_at' => $startsAt,
                            'ends_at' => $endsAt,
                            'hours' => $data->hours,
                            'amount' => (string) $finalAmount->getAmount(),
                            'override_amount' => $overrideTotal === null ? null : (string) $overrideTotal->getAmount(),
                        ]));
                    } catch (QueryException $exception) {
                        if ($exception->getCode() === '23P01') {
                            throw new ReservationRefused($refuse(ReservationResult::REFUSAL_NOT_AVAILABLE, $date));
                        }

                        throw $exception;
                    }

                    if ($data->childAges !== []) {
                        $unit->childAges()->createMany(array_map(static fn (int $age): array => ['age' => $age], $data->childAges));
                    }

                    foreach ($data->addOns as $addOn) {
                        $addOnResult = ($this->addUnitAddOn)($actor, $unit, $addOn);

                        if ($addOnResult->isRefused()) {
                            throw new ReservationRefused(ReservationResult::refused((string) $addOnResult->refusal, $lineIndex));
                        }
                    }

                    ($this->syncReservationStatus)($reservation);
                    $routing = ($this->syncRoutingRules)($reservation);

                    activity()
                        ->performedOn($reservation)
                        ->causedBy($actor)
                        ->event('reservation.unit_added')
                        ->withProperties([
                            'property_id' => $reservation->property_id,
                            'reservation_unit_id' => $unit->id,
                            'room_type_id' => $lockedRoomType->id,
                            'room_id' => $room->id,
                            'stay_type' => StayType::DayUse->value,
                            'starts_at' => substr($startsAt, 0, 5),
                            'ends_at' => substr($endsAt, 0, 5),
                        ])
                        ->tap(static function (Activity $activity) use ($reservation): void {
                            $activity->property_id = $reservation->property_id;
                        })
                        ->log('Day-use unit added to reservation');

                    return ReservationResult::created($reservation, $routing->unitsWithPostedRoomLines, $unit);
                },
            );
        } catch (ActionRefused $refused) {
            return $refuse($refused->errorCode === 'room_type_not_found' ? ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND : ReservationResult::REFUSAL_NOT_AVAILABLE, $date);
        }
    }
}
