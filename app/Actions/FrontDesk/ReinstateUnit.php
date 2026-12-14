<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Events\FrontDesk\StayReinstated;
use App\Events\Reservations\ReservationChanged;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\DayUseAvailability;
use App\Services\Availability\NightAvailability;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use Illuminate\Support\Facades\DB;

/**
 * Reinstates a Cancelled or NoShow unit to Confirmed under lock after rechecking availability
 * and recalculating rates while preserving price overrides and clearing room/bed assignments.
 */
final class ReinstateUnit
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private AvailabilityService $availability,
        private DayUseAvailability $dayUseAvailability,
        private RateQuoteService $rateQuoteService,
        private SyncReservationStatus $syncReservationStatus,
    ) {}

    public function __invoke(User $actor, ReservationUnit $unit, string $reason): UnitStayResult
    {
        return DB::transaction(function () use ($actor, $unit, $reason): UnitStayResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! $locked->status->canTransitionTo(UnitStatus::Confirmed)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $reason = trim($reason);

            if ($reason === '') {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($locked->stay_type === StayType::DayUse) {
                return $this->reinstateDayUse($actor, $locked, $reason, $businessDate->toDateString());
            }

            if ($businessDate->toDateString() >= $locked->departure_date->toDateString()) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_STAY_ENDED);
            }

            $roomType = RoomType::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($locked->room_type_id);
            $arrival = $locked->arrival_date->toImmutable()->startOfDay();
            $departure = $locked->departure_date->toImmutable()->startOfDay();

            if (array_any($this->availability->nights($roomType, $arrival, $departure), static fn (NightAvailability $n): bool => $n->available < 1)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NOT_AVAILABLE);
            }

            $childAges = array_values($locked->childAges()->pluck('age')->map(static fn (mixed $age): int => (int) $age)->all());
            $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
                $locked->ratePlan()->firstOrFail(),
                $roomType,
                $arrival,
                $departure,
                $locked->adults,
                $childAges,
                1,
            ));

            if ($quote->isRefused()) {
                return UnitStayResult::refused((string) $quote->refusal);
            }

            $nights = $locked->nights()->get()->keyBy(static fn (UnitNight $n): string => $n->date->toDateString());

            foreach ($quote->nights as $price) {
                $night = $nights->get($price->date->toDateString());

                if ($night === null) {
                    continue;
                }

                $night->forceFill([
                    'room_id' => null,
                    'bed_id' => null,
                    'base_amount' => (string) $price->base->getAmount(),
                    'extra_amount' => (string) $price->extra->getAmount(),
                    'supplement_amount' => (string) $price->supplement->getAmount(),
                    'discount_amount' => (string) $price->discountAmount->getAmount(),
                    'amount' => $night->override_amount ?? (string) $price->net()->getAmount(),
                ])->save();
            }

            $previousStatus = $locked->status;
            $locked->status = UnitStatus::Confirmed;
            $locked->save();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_reinstated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'from_status' => $previousStatus->value,
                    'reason' => $reason,
                    'business_date' => $businessDate->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Unit reinstated');

            ($this->syncReservationStatus)($locked->reservation);

            event(new ReservationChanged(
                $locked->property_id,
                $arrival->toDateString(),
                $departure->subDay()->toDateString(),
                $locked->room_type_id,
                $locked->rate_plan_id,
            ));

            StayReinstated::dispatch($locked->property_id, $locked->reservation_id, $locked->id);

            return UnitStayResult::done($locked);
        });
    }

    private function reinstateDayUse(User $actor, ReservationUnit $locked, string $reason, string $today): UnitStayResult
    {
        $dayUse = $locked->dayUse()->lockForUpdate()->firstOrFail();

        if ($today > $dayUse->date->toDateString()) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_STAY_ENDED);
        }

        $roomType = RoomType::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($locked->room_type_id);

        if ($dayUse->room_id !== null) {
            Room::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($dayUse->room_id);
        }

        if ($dayUse->room_id === null || ! $this->dayUseAvailability->isFree($roomType, $dayUse->room_id, $dayUse->date, $dayUse->starts_at, $dayUse->ends_at, $locked->id)) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_NOT_AVAILABLE);
        }

        $amount = $dayUse->override_amount;

        if ($amount === null) {
            $quote = $this->rateQuoteService->quoteDayUse($roomType, $locked->ratePlan()->firstOrFail(), $dayUse->date, $dayUse->hours);

            if ($quote->isRefused() || $quote->amount === null) {
                return UnitStayResult::refused((string) ($quote->refusal ?? 'rate_missing'));
            }

            $amount = (string) $quote->amount->getAmount();
        }

        $dayUse->forceFill(['amount' => $amount, 'released_at' => null])->save();
        $locked->status = UnitStatus::Confirmed;
        $locked->save();

        ($this->syncReservationStatus)($locked->reservation);

        StayReinstated::dispatch($locked->property_id, $locked->reservation_id, $locked->id);

        return UnitStayResult::done($locked);
    }
}
