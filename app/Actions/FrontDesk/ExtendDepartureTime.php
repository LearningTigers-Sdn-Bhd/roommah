<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Availability\DayUseAvailability;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\StayDay;
use App\Services\FrontDesk\UnitPolicyFeeQuote;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Extends a CheckedIn unit's departure_time on its departure date and posts the late check-out fee.
 */
final class ExtendDepartureTime
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UnitPolicyFeeQuote $policyFeeQuote,
        private DayUseAvailability $dayUseAvailability,
        private PostUnitPolicyFee $postUnitPolicyFee,
        private SyncReservationStatus $syncReservationStatus,
        private StayDay $stayDay,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        string $newTime,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
    ): UnitStayResult {
        return DB::transaction(function () use ($actor, $unit, $newTime, $doNotCharge, $reason, $expectedFee): UnitStayResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if ($locked->status !== UnitStatus::CheckedIn) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $property = $locked->property()->with('settings')->firstOrFail();
            $businessDate = $this->currentBusinessDate->date($property);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($this->stayDay->forCheckOut($property, $businessDate)->toDateString() !== $locked->departure_date->toDateString()) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NOT_DEPARTURE_DATE);
            }

            $previousTime = substr((string) $locked->departure_time, 0, 5);

            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $newTime) !== 1 || $newTime <= $previousTime) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_TIME_NOT_LATER);
            }

            $roomId = $locked->nights()->whereNotNull('room_id')->orderByDesc('date')->value('room_id');

            if ($roomId !== null && $this->dayUseAvailability->hasLiveBlockBetween($locked->property_id, (int) $roomId, $locked->departure_date, $previousTime, $newTime)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_ROOM_NOT_FREE);
            }

            $reason = filled($reason) ? trim((string) $reason) : null;

            if ($doNotCharge && $reason === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            $policy = RoomRevenuePolicy::query()
                ->where('property_id', $locked->property_id)
                ->where('code', SystemTransactionCode::LateCheckoutRevenue->value)
                ->first();

            if ($policy === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_POLICY_NOT_FOUND);
            }

            $charge = $this->policyFeeQuote->calculate($policy, $locked, $businessDate);
            $fee = (string) $charge->amount->getAmount();
            $postsFee = ! $doNotCharge && ! $charge->amount->isZero();

            if ($postsFee && $expectedFee !== null && ! BigDecimal::of($expectedFee)->isEqualTo($fee)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_FEE_CHANGED);
            }

            $feeLineId = null;

            if ($postsFee) {
                $posted = ($this->postUnitPolicyFee)(
                    $actor,
                    $locked,
                    $policy,
                    $charge->amount,
                    (string) __('Late check-out fee'),
                    'late_checkout',
                    $businessDate->toDateString(),
                );

                if ($posted->isRefused()) {
                    return UnitStayResult::refused((string) $posted->refusal);
                }

                $feeLineId = $posted->lines[0]->id ?? null;
            }

            $locked->departure_time = $newTime.':00';
            $locked->save();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_departure_time_extended')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'previous_departure_time' => $previousTime,
                    'departure_time' => $newTime,
                    'fee' => $fee,
                    'fee_folio_line_id' => $feeLineId,
                    'did_not_charge' => $doNotCharge,
                    'reason' => $reason,
                    'business_date' => $businessDate->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Late check-out');

            ($this->syncReservationStatus)($locked->reservation);

            return UnitStayResult::done($locked, $postsFee ? $fee : '0.00');
        });
    }
}
