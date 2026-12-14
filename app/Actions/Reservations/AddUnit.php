<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Actions\Availability\ClaimInventory;
use App\Data\Reservations\NewUnitData;
use App\Enums\Catalogues\DiscountScope;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Events\Reservations\ReservationChanged;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\Discount;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\NightAvailability;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteService;
use App\Services\Reservations\UnitPlanEligibility;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * Adds one overnight unit (room or bed) to a reservation inside a transaction under inventory lock.
 */
final class AddUnit
{
    public function __construct(
        private ClaimInventory $claimInventory,
        private AvailabilityService $availability,
        private RateQuoteService $rateQuoteService,
        private UnitNightPricer $pricer,
        private SyncReservationStatus $syncReservationStatus,
        private SyncRoutingRules $syncRoutingRules,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private AddUnitAddOn $addUnitAddOn,
        private AddDayUseUnit $addDayUseUnit,
        private UnitPlanEligibility $planEligibility,
    ) {}

    public function __invoke(
        ?User $actor,
        Reservation $reservation,
        NewUnitData $data,
        int $lineIndex = 0,
        ?int $roomCount = null,
        bool $inventoryAlreadyLocked = false,
        bool $fromChannel = false,
    ): ReservationResult {
        try {
            return DB::transaction(fn (): ReservationResult => $this->add($actor, $reservation, $data, $lineIndex, $roomCount, $inventoryAlreadyLocked, $fromChannel));
        } catch (ReservationRefused $refused) {
            return $refused->result;
        } catch (ActionRefused $refused) {
            return ReservationResult::refused($this->mapClaimRefusal($refused->errorCode), $lineIndex);
        }
    }

    private function add(
        ?User $actor,
        Reservation $reservation,
        NewUnitData $data,
        int $lineIndex,
        ?int $roomCount,
        bool $inventoryAlreadyLocked,
        bool $fromChannel,
    ): ReservationResult {
        $refuse = static fn (string $code, mixed $date = null): ReservationResult => ReservationResult::refused($code, $lineIndex, $date);

        $status = Reservation::query()->whereKey($reservation->id)->lockForUpdate()->value('status');

        if (in_array($status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
            return $refuse(ReservationResult::REFUSAL_RESERVATION_CLOSED);
        }

        if ($reservation->units()->where('stay_type', '<>', $data->stayType->value)->exists()) {
            return $refuse(ReservationResult::REFUSAL_STAY_TYPE_MISMATCH);
        }

        $roomType = RoomType::query()->where('property_id', $reservation->property_id)->active()->find($data->roomTypeId);
        $ratePlan = RatePlan::query()->where('property_id', $reservation->property_id)->find($data->ratePlanId);

        if ($roomType === null || $ratePlan === null) {
            return $refuse(ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND);
        }

        if (($planRefusal = $this->planEligibility->refusal($ratePlan, $roomType, $reservation->company_id, $fromChannel)) !== null) {
            return $refuse($planRefusal);
        }

        if ($data->stayType === StayType::DayUse) {
            if ($fromChannel) {
                return $refuse(ReservationResult::REFUSAL_DAY_USE_NOT_FOR_CHANNEL);
            }

            return ($this->addDayUseUnit)($actor, $reservation, $data, $roomType, $ratePlan, $lineIndex);
        }

        if ($ratePlan->pricing_basis === PricingBasis::DayUse) {
            return $refuse(RateQuote::REFUSAL_PLAN_NOT_NIGHTLY);
        }

        $arrival = $data->arrivalDate->startOfDay();
        $departure = $data->departureDate->startOfDay();

        if ($departure->lte($arrival)) {
            return $refuse(ReservationResult::REFUSAL_INVALID_STAY);
        }

        $property = $reservation->property;
        $today = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

        if ($arrival->lt($today) && ! $data->pastStayImport && ! $fromChannel) {
            return $refuse(ReservationResult::REFUSAL_ARRIVAL_IN_PAST);
        }

        if ($data->adults < 1 && ! $this->rateQuoteService->isChildBed($roomType, $data->adults, $data->childAges)) {
            return $refuse(ReservationResult::REFUSAL_ADULTS_REQUIRED);
        }

        if (array_any($data->childAges, static fn (int $age): bool => $age < 0 || $age > 17)) {
            return $refuse(ReservationResult::REFUSAL_CHILD_AGE_INVALID);
        }

        if (! $fromChannel && $roomType->sell_unit === SellUnit::Room && ($data->adults > $roomType->max_adults || count($data->childAges) > $roomType->max_children)) {
            return $refuse(ReservationResult::REFUSAL_OCCUPANCY_EXCEEDED);
        }

        if (! $fromChannel && ($ratePlan->min_rooms !== null || $ratePlan->max_rooms !== null) && $roomType->sell_unit === SellUnit::Room) {
            $rooms = $roomCount ?? $this->roomsAfterAdding($reservation);

            if ($ratePlan->min_rooms !== null && $rooms < $ratePlan->min_rooms) {
                return $refuse(ReservationResult::REFUSAL_ROOMS_BELOW_MIN);
            }

            if ($ratePlan->max_rooms !== null && $rooms > $ratePlan->max_rooms) {
                return $refuse(ReservationResult::REFUSAL_ROOMS_ABOVE_MAX);
            }
        }

        if ($data->discountId !== null && ! $this->isRoomOnlyDiscountOf($reservation, $data->discountId)) {
            return $refuse(ReservationResult::REFUSAL_DISCOUNT_NOT_ALLOWED);
        }

        $write = function (RoomType $lockedRoomType) use ($actor, $reservation, $ratePlan, $arrival, $departure, $data, $lineIndex, $property, $refuse, $fromChannel): ReservationResult {
            $soldOut = array_find(
                $this->availability->nights($lockedRoomType, $arrival, $departure),
                static fn (NightAvailability $night): bool => $night->available < 1,
            );

            if ($soldOut !== null && ! $fromChannel) {
                return $refuse(ReservationResult::REFUSAL_NOT_AVAILABLE, $soldOut->date);
            }

            $priced = $this->pricer->price($actor, $reservation, $lockedRoomType, $ratePlan, $arrival, $departure, $data, $lineIndex, $fromChannel);

            if ($priced instanceof ReservationResult) {
                return $priced;
            }

            $firstUnit = $reservation->units()->oldest('id')->first(['arrival_time', 'departure_time']);

            /** @var ReservationUnit $unit */
            $unit = $reservation->units()->make([
                'room_type_id' => $lockedRoomType->id,
                'rate_plan_id' => $ratePlan->id,
                'arrival_date' => $arrival,
                'departure_date' => $departure,
                'arrival_time' => $data->arrivalTime ?? ($firstUnit !== null ? $firstUnit->arrival_time : null) ?? $property->settings->check_in_time ?? '15:00',
                'departure_time' => $data->departureTime ?? ($firstUnit !== null ? $firstUnit->departure_time : null) ?? $property->settings->check_out_time ?? '11:00',
                'adults' => $data->adults,
                'children' => count($data->childAges),
                'discount_id' => $data->discountId,
                'late_arrival_expected' => $data->lateArrivalExpected,
            ]);
            $unit->forceFill([
                'property_id' => $reservation->property_id,
                'status' => UnitStatus::Confirmed,
                'stay_type' => StayType::Overnight,
                'over_capacity' => $soldOut !== null,
            ])->save();

            $unit->nights()->createMany($priced['nights']);

            if ($data->childAges !== []) {
                $unit->childAges()->createMany(array_map(static fn (int $age): array => ['age' => $age], $data->childAges));
            }

            foreach ($data->addOns as $addOn) {
                $addOnResult = ($this->addUnitAddOn)($actor, $unit, $addOn);

                if ($addOnResult->isRefused()) {
                    throw new ReservationRefused(ReservationResult::refused((string) $addOnResult->refusal, $lineIndex));
                }
            }

            $this->log($actor, $reservation, $unit, $priced['restriction_override'], $priced['override_total'], $data->overrideReason, $soldOut?->date->toDateString());
            ($this->syncReservationStatus)($reservation);
            $routing = ($this->syncRoutingRules)($reservation);

            event(new ReservationChanged(
                $reservation->property_id,
                $arrival->toDateString(),
                $departure->subDay()->toDateString(),
                $lockedRoomType->id,
                $ratePlan->id,
            ));

            return ReservationResult::created($reservation, $routing->unitsWithPostedRoomLines, $unit);
        };

        if ($inventoryAlreadyLocked) {
            return $write($roomType);
        }

        return ($this->claimInventory)($roomType, $arrival, $departure, 1, $write, allowOverCapacity: $fromChannel);
    }

    private function isRoomOnlyDiscountOf(Reservation $reservation, int $discountId): bool
    {
        return Discount::query()
            ->where('property_id', $reservation->property_id)
            ->active()
            ->where('scope', DiscountScope::RoomOnly)
            ->whereKey($discountId)
            ->exists();
    }

    private function roomsAfterAdding(Reservation $reservation): int
    {
        return $reservation->units()
            ->whereIn('status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->whereHas('roomType', static fn ($q) => $q->where('sell_unit', SellUnit::Room->value))
            ->count() + 1;
    }

    private function mapClaimRefusal(string $code): string
    {
        return match ($code) {
            'room_type_not_found' => ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND,
            'invalid_stay_dates' => ReservationResult::REFUSAL_INVALID_STAY,
            default => ReservationResult::REFUSAL_NOT_AVAILABLE,
        };
    }

    /**
     * @param  array{reason: string, violations: list<string>}|null  $restrictionOverride
     */
    private function log(
        ?User $actor,
        Reservation $reservation,
        ReservationUnit $unit,
        ?array $restrictionOverride,
        ?Money $overrideTotal,
        ?string $overrideReason,
        ?string $overCapacityDate = null,
    ): void {
        $properties = [
            'property_id' => $reservation->property_id,
            'reservation_unit_id' => $unit->id,
            'room_type_id' => $unit->room_type_id,
            'rate_plan_id' => $unit->rate_plan_id,
            'arrival_date' => $unit->arrival_date->toDateString(),
            'departure_date' => $unit->departure_date->toDateString(),
        ];

        if ($restrictionOverride !== null) {
            $properties['restriction_override_reason'] = $restrictionOverride['reason'];
            $properties['restriction_violations'] = $restrictionOverride['violations'];
        }

        if ($overrideTotal !== null) {
            $properties['override_total'] = (string) $overrideTotal->getAmount();
            $properties['override_reason'] = trim((string) $overrideReason) === '' ? null : trim((string) $overrideReason);
        }

        if ($overCapacityDate !== null) {
            $properties['over_capacity'] = true;
            $properties['over_capacity_date'] = $overCapacityDate;
        }

        activity()->performedOn($reservation)->causedBy($actor)->event('reservation.unit_added')->withProperties($properties)
            ->tap(static function (Activity $activity) use ($reservation): void {
                $activity->property_id = $reservation->property_id;
            })->log('Unit added to reservation');
    }
}
