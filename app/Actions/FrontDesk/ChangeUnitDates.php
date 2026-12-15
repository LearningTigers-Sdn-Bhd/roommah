<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Events\FrontDesk\StayDatesChanged;
use App\Events\Reservations\ReservationChanged;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\CarriedRooms;
use App\Services\FrontDesk\StayDateChangePlan;
use App\Services\Reservations\StayExtras;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Changes the arrival and/or departure dates of an overnight unit atomically under lock.
 * Delegates validation, restriction/availability checks, and quoting to StayDateChangePlan.
 */
final class ChangeUnitDates
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private StayDateChangePlan $planner,
        private CarriedRooms $carriedRooms,
        private ProcessEarlyDeparture $processEarlyDeparture,
        private AddNightlyAddOnRows $addNightlyAddOnRows,
        private SyncReservationStatus $syncReservationStatus,
        private StayExtras $stayExtras,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        ?string $restrictionOverrideReason = null,
        bool $allowArrivedEarlier = false,
        ?string $expectedFingerprint = null,
        bool $fromChannel = false,
    ): StayDatesResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $arrival, $departure, $doNotCharge, $reason, $expectedFee, $restrictionOverrideReason, $allowArrivedEarlier, $expectedFingerprint, $fromChannel): StayDatesResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
                $roomType = RoomType::query()->where('property_id', $locked->property_id)->lockForUpdate()->findOrFail($locked->room_type_id);

                $plan = $this->planner->plan($locked, $arrival, $departure, $restrictionOverrideReason, $allowArrivedEarlier, $fromChannel);

                if ($plan->isRefused()) {
                    return StayDatesResult::refused((string) $plan->refusal);
                }

                if ($expectedFingerprint !== null && $expectedFingerprint !== '' && ! hash_equals($plan->fingerprint, $expectedFingerprint)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_AMOUNT_CHANGED);
                }

                $businessDate = $this->currentBusinessDate->date($locked->property);

                if ($businessDate === null) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
                }

                $newArrival = CarbonImmutable::instance($arrival)->startOfDay();
                $newDeparture = CarbonImmutable::instance($departure)->startOfDay();
                $oldArrival = $locked->arrival_date->toImmutable()->startOfDay();
                $oldDeparture = $locked->departure_date->toImmutable()->startOfDay();
                $previousNights = $locked->nights()->orderBy('date')->get();
                $fee = '0.00';
                $feePosted = false;

                if ($newDeparture->lt($oldDeparture)) {
                    $applyPolicy = $locked->status === UnitStatus::CheckedIn && $newArrival->equalTo($oldArrival);
                    $early = ($this->processEarlyDeparture)(
                        $actor,
                        $locked,
                        $newDeparture,
                        $doNotCharge,
                        $reason,
                        $expectedFee,
                        $applyPolicy,
                        $newArrival,
                    );

                    if ($early->isRefused()) {
                        throw new UnitStayRefused(UnitStayResult::refused((string) $early->refusal));
                    }

                    $fee = $early->fee;
                    $feePosted = $early->feePosted;
                }

                $locked->nights()->whereDate('date', '<', $newArrival->toDateString())->delete();
                $locked->addOns()
                    ->whereNull('folio_line_id')
                    ->whereNotNull('service_date')
                    ->whereDate('service_date', '<', $newArrival->toDateString())
                    ->delete();

                $locked->forceFill([
                    'arrival_date' => $newArrival,
                    'departure_date' => $newDeparture,
                    'over_capacity' => $locked->over_capacity || $plan->overCapacity,
                ])->save();

                $this->stayExtras->datesChanged($actor, $locked, $oldArrival, $oldDeparture);

                if ($plan->overCapacity) {
                    activity()
                        ->performedOn($locked->reservation)
                        ->causedBy($actor)
                        ->event('reservation.over_capacity')
                        ->withProperties([
                            'property_id' => $locked->property_id,
                            'reservation_unit_id' => $locked->id,
                            'room_type_id' => $locked->room_type_id,
                            'arrival_date' => $newArrival->toDateString(),
                            'departure_date' => $newDeparture->toDateString(),
                        ])
                        ->tap(static function (Activity $activity) use ($locked): void {
                            $activity->property_id = $locked->property_id;
                        })
                        ->log('Channel booking modified over capacity');
                }

                $unassigned = $this->addNights($locked, $roomType, $plan->addedNights, $plan->prices, $previousNights, $plan->template);
                foreach ($previousNights as $night) {
                    $price = $plan->prices[$night->date->toDateString()] ?? null;
                    if ($price !== null && array_key_exists('override_amount', $price) && $night->date->gte($newArrival) && $night->date->lt($newDeparture)) {
                        $night->fill($price)->save();
                    }
                }
                ($this->addNightlyAddOnRows)($locked, $plan->addedNights, $businessDate);

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.unit_dates_changed')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'arrival_date' => $newArrival->toDateString(),
                        'departure_date' => $newDeparture->toDateString(),
                        'previous_arrival_date' => $oldArrival->toDateString(),
                        'previous_departure_date' => $oldDeparture->toDateString(),
                        'previous_total' => $plan->previousTotal,
                        'total' => $plan->newTotal,
                        'fee' => $fee,
                        'did_not_charge' => $doNotCharge,
                        'reason' => filled($reason) ? trim((string) $reason) : null,
                        'unassigned_nights' => $unassigned,
                        'business_date' => $businessDate->toDateString(),
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Unit dates changed');

                ($this->syncReservationStatus)($locked->reservation);

                event(new ReservationChanged(
                    $locked->property_id,
                    $oldArrival->toDateString(),
                    $oldDeparture->subDay()->toDateString(),
                    $locked->room_type_id,
                    $locked->rate_plan_id,
                ));
                event(new ReservationChanged(
                    $locked->property_id,
                    $newArrival->toDateString(),
                    $newDeparture->subDay()->toDateString(),
                    $locked->room_type_id,
                    $locked->rate_plan_id,
                ));

                StayDatesChanged::dispatch(
                    $locked->property_id,
                    $locked->reservation_id,
                    $locked->id,
                    $oldArrival->toDateString(),
                    $oldDeparture->toDateString(),
                    $newArrival->toDateString(),
                    $newDeparture->toDateString(),
                );

                return StayDatesResult::done($locked, $fee, $feePosted, $unassigned);
            }, 3);
        } catch (UnitStayRefused $refused) {
            return StayDatesResult::refused((string) $refused->result->refusal);
        }
    }

    /**
     * @param  list<CarbonImmutable>  $added
     * @param  array<string, array{base_amount: string, extra_amount: string, supplement_amount: string, discount_amount: string, amount: string}>  $prices
     * @param  Collection<int, UnitNight>  $previous
     */
    private function addNights(
        ReservationUnit $unit,
        RoomType $roomType,
        array $added,
        array $prices,
        Collection $previous,
        ?UnitNight $template,
    ): int {
        $unassigned = 0;

        foreach ($this->carriedRooms->forRuns($unit, $roomType, $previous, $this->planner->runs($added), $unit->arrival_date->toImmutable(), $unit->departure_date->toImmutable()) as ['dates' => $run, 'carried' => $carried, 'free' => $free]) {
            foreach ($run as $date) {
                $amounts = $prices[$date->toDateString()]
                    ?? ($template !== null ? [
                        'base_amount' => (string) $template->base_amount,
                        'extra_amount' => (string) $template->extra_amount,
                        'supplement_amount' => (string) $template->supplement_amount,
                        'discount_amount' => (string) $template->discount_amount,
                        'amount' => (string) $template->amount,
                    ] : []);

                $unit->nights()->create([
                    'date' => $date->toDateString(),
                    'rate_plan_id' => $unit->rate_plan_id,
                    'room_id' => $free && $roomType->sell_unit === SellUnit::Room ? $carried : null,
                    'bed_id' => $free && $roomType->sell_unit === SellUnit::Bed ? $carried : null,
                    ...$amounts,
                ]);
            }

            if ($carried !== null && ! $free) {
                $unassigned += count($run);
            }
        }

        return $unassigned;
    }
}
