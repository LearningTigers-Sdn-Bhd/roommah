<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\SyncReservationStatus;
use App\Enums\Catalogues\SystemTransactionCode;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Events\FrontDesk\StayNoShow;
use App\Events\Reservations\ReservationChanged;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\OpenBusinessDate;
use App\Services\FrontDesk\UnitPolicyFeeQuote;
use App\Services\Reservations\StayExtras;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Marks a Confirmed unit as NoShow on or after its arrival date, posting applicable policy fee & taxes
 * and immediately releasing assigned rooms/beds.
 */
final class MarkNoShow
{
    public function __construct(
        private OpenBusinessDate $dates,
        private UnitPolicyFeeQuote $policyFeeQuote,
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
        ?AuditingDate $audit = null,
    ): UnitStayResult {
        return DB::transaction(function () use ($actor, $unit, $doNotCharge, $reason, $expectedFee, $removeAddOns, $audit): UnitStayResult {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! $locked->status->canTransitionTo(UnitStatus::NoShow)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
            }

            $businessDate = $this->dates->lockForProperty($locked->property_id, $audit);

            if ($businessDate === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            if ($businessDate->toDateString() < $locked->arrival_date->toDateString()) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_ARRIVAL_NOT_REACHED);
            }

            $reason = filled($reason) ? trim((string) $reason) : null;

            if ($doNotCharge && $reason === null) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
            }

            return $this->applyPolicy($actor, $locked, $businessDate, $doNotCharge, $reason, $expectedFee, $removeAddOns, $audit);
        });
    }

    private function applyPolicy(
        ?User $actor,
        ReservationUnit $locked,
        CarbonImmutable $businessDate,
        bool $doNotCharge,
        ?string $reason,
        ?string $expectedFee,
        bool $removeAddOns,
        ?AuditingDate $audit,
    ): UnitStayResult {
        $policy = RoomRevenuePolicy::query()
            ->where('property_id', $locked->property_id)
            ->where('code', SystemTransactionCode::NoShowRevenue->value)
            ->first();

        if ($policy === null) {
            return UnitStayResult::refused(UnitStayResult::REFUSAL_POLICY_NOT_FOUND);
        }

        $charge = $this->policyFeeQuote->calculate($policy, $locked, $businessDate);
        $feeAmount = (string) $charge->amount->getAmount();
        $postsFee = ! $doNotCharge && ! $charge->amount->isZero();
        $feeLineId = null;

        if ($postsFee) {
            if ($expectedFee !== null && ! BigDecimal::of($expectedFee)->isEqualTo($feeAmount)) {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_FEE_CHANGED);
            }

            $posted = ($this->postUnitPolicyFee)(
                $actor, $locked, $policy, $charge->amount, (string) __('No-show fee'),
                'no_show', $businessDate->toDateString(), $audit,
            );

            if ($posted->isRefused()) {
                return UnitStayResult::refused((string) $posted->refusal);
            }

            $feeLineId = $posted->line()?->id;
        }

        $this->complete($actor, $locked, $businessDate, $removeAddOns, $doNotCharge, $reason, $feeAmount, $feeLineId);

        return UnitStayResult::done($locked, $postsFee ? $feeAmount : '0.00');
    }

    private function complete(
        ?User $actor,
        ReservationUnit $locked,
        CarbonImmutable $businessDate,
        bool $removeAddOns,
        bool $doNotCharge,
        ?string $reason,
        string $feeAmount,
        ?int $feeLineId,
    ): void {
        $removedAddOnIds = $removeAddOns ? ($this->removeUnpostedAddOns)($actor, $locked) : [];
        $this->stayExtras->cancelled($actor, $locked);
        $released = ($this->releaseUnitRooms)($locked);

        $locked->status = UnitStatus::NoShow;
        $locked->save();

        activity()
            ->performedOn($locked->reservation)
            ->causedBy($actor)
            ->event('reservation.unit_no_show')
            ->withProperties([
                'property_id' => $locked->property_id,
                'reservation_unit_id' => $locked->id,
                'fee' => $feeAmount,
                'fee_folio_line_id' => $feeLineId,
                'did_not_charge' => $doNotCharge,
                'reason' => $reason,
                'removed_add_on_ids' => $removedAddOnIds,
                'released_room_ids' => $released['room_ids'],
                'released_bed_ids' => $released['bed_ids'],
                'business_date' => $businessDate->toDateString(),
            ])
            ->tap(static function (Activity $activity) use ($locked): void {
                $activity->property_id = $locked->property_id;
            })
            ->log('Unit marked as no-show');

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

        StayNoShow::dispatch($locked->property_id, $locked->reservation_id, $locked->id);
    }
}
