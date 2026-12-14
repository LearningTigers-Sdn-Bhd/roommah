<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Events\FrontDesk\StayCancelled;
use App\Events\Reservations\ReservationChanged;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\UnitPolicyFeeQuote;
use App\Services\Reservations\CancellationPolicy;
use App\Services\Reservations\StayExtras;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/**
 * Cancels one Confirmed unit under lock, posts applicable cancellation fee & taxes,
 * releases assigned rooms/beds immediately, preserves historical nights and posted add-ons.
 */
final class CancelUnit
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UnitPolicyFeeQuote $policyFeeQuote,
        private CancellationPolicy $cancellationPolicy,
        private PostUnitPolicyFee $postUnitPolicyFee,
        private RemoveUnpostedAddOns $removeUnpostedAddOns,
        private ReleaseUnitRooms $releaseUnitRooms,
        private SyncReservationStatus $syncReservationStatus,
        private StayExtras $stayExtras,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        bool $removeAddOns = false,
    ): UnitStayResult {
        return DB::transaction(function () use ($actor, $unit, $doNotCharge, $reason, $expectedFee, $removeAddOns): UnitStayResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! $locked->status->canTransitionTo(UnitStatus::Cancelled)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $businessDate = $this->currentBusinessDate->date($locked->property);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $reason = filled($reason) ? trim((string) $reason) : null;

            if ($doNotCharge && $reason === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            $policy = $this->cancellationPolicy->forReservation($locked->property_id, $locked->reservation_id);

            if ($policy === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_POLICY_NOT_FOUND);
            }

            $charge = $this->policyFeeQuote->calculate($policy, $locked, $businessDate);
            $feeAmount = (string) $charge->amount->getAmount();
            $postsFee = ! $doNotCharge && ! $charge->amount->isZero();

            if ($postsFee && $expectedFee !== null && ! BigDecimal::of($expectedFee)->isEqualTo($feeAmount)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_FEE_CHANGED);
            }

            $feeLineId = null;

            if ($postsFee) {
                $posted = ($this->postUnitPolicyFee)(
                    $actor,
                    $locked,
                    $policy,
                    $charge->amount,
                    (string) __('Cancellation fee'),
                    'cancel',
                    $businessDate->toDateString(),
                );

                if ($posted->isRefused()) {
                    return UnitStayResult::refused((string) $posted->refusal);
                }

                $feeLineId = $posted->lines[0]->id ?? null;
            }

            $removedAddOnIds = $removeAddOns ? ($this->removeUnpostedAddOns)($actor, $locked) : [];
            $this->stayExtras->cancelled($actor, $locked);
            $released = ($this->releaseUnitRooms)($locked);

            $locked->status = UnitStatus::Cancelled;
            $locked->save();

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.unit_cancelled')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'fee' => $feeAmount,
                    'fee_folio_line_id' => $feeLineId,
                    'did_not_charge' => $doNotCharge,
                    'within_free_window' => $charge->withinFreeWindow,
                    'reason' => $reason,
                    'removed_add_on_ids' => $removedAddOnIds,
                    'released_room_ids' => $released['room_ids'],
                    'released_bed_ids' => $released['bed_ids'],
                    'business_date' => $businessDate->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Unit cancelled');

            ($this->syncReservationStatus)($locked->reservation);

            if ($locked->stay_type === StayType::Overnight) {
                event(new ReservationChanged(
                    $locked->property_id,
                    $locked->arrival_date->toDateString(),
                    $locked->departure_date->subDay()->toDateString(),
                    $locked->room_type_id,
                    $locked->rate_plan_id,
                ));
            }

            StayCancelled::dispatch($locked->property_id, $locked->reservation_id, $locked->id);

            return UnitStayResult::done($locked, $postsFee ? $feeAmount : '0.00');
        });
    }
}
