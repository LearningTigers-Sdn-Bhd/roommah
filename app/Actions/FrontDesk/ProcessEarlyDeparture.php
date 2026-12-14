<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Events\FrontDesk\StayDatesChanged;
use App\Events\Reservations\ReservationChanged;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\UnitPolicyFeeQuote;
use App\Services\FrontDesk\UnpostedAddOnsAfter;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shortens a stay to an earlier departure date, posting the early departure policy fee when applicable
 * and removing unused nights and unposted add-ons.
 */
final class ProcessEarlyDeparture
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private UnitPolicyFeeQuote $policyFeeQuote,
        private PostUnitPolicyFee $postUnitPolicyFee,
        private UnpostedAddOnsAfter $unpostedAddOnsAfter,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        CarbonImmutable $newDeparture,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        bool $applyPolicy = true,
        ?CarbonImmutable $newArrival = null,
    ): StayDatesResult {
        return DB::transaction(function () use ($actor, $unit, $newDeparture, $doNotCharge, $reason, $expectedFee, $applyPolicy, $newArrival): StayDatesResult {
            $businessDate = $this->currentBusinessDate->date($unit->property);

            if ($businessDate === null) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
            }

            $departure = $newDeparture->startOfDay();

            if ($departure->gte($unit->departure_date->startOfDay())) {
                return StayDatesResult::refused(UnitStayResult::REFUSAL_NOT_SHORTER);
            }

            $fee = '0.00';
            $postsFee = false;

            if ($applyPolicy) {
                $reason = filled($reason) ? trim((string) $reason) : null;

                if ($doNotCharge && $reason === null) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
                }

                $policy = RoomRevenuePolicy::query()
                    ->where('property_id', $unit->property_id)
                    ->where('code', SystemTransactionCode::EarlyDepartureRevenue->value)
                    ->first();

                if ($policy === null) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_POLICY_NOT_FOUND);
                }

                $charge = $this->policyFeeQuote->calculate($policy, $unit, $businessDate, $departure);
                $fee = (string) $charge->amount->getAmount();
                $postsFee = ! $doNotCharge && ! $charge->amount->isZero();

                if ($postsFee && $expectedFee !== null && ! BigDecimal::of($expectedFee)->isEqualTo($fee)) {
                    return StayDatesResult::refused(UnitStayResult::REFUSAL_FEE_CHANGED);
                }

                if ($postsFee) {
                    $posted = ($this->postUnitPolicyFee)(
                        $actor,
                        $unit,
                        $policy,
                        $charge->amount,
                        (string) __('Early departure fee'),
                        'early_departure',
                        $businessDate->toDateString(),
                    );

                    if ($posted->isRefused()) {
                        return StayDatesResult::refused((string) $posted->refusal);
                    }
                }
            }

            $unit->nights()->whereDate('date', '>=', $departure->toDateString())->delete();
            $this->unpostedAddOnsAfter->query($unit, $departure)->delete();

            $previousArrival = $unit->arrival_date->toDateString();
            $previousDeparture = $unit->departure_date->toDateString();
            $unit->departure_date = $departure;

            if ($newArrival !== null) {
                $unit->arrival_date = $newArrival->startOfDay();
            }

            $unit->save();

            event(new ReservationChanged(
                $unit->property_id,
                $departure->toDateString(),
                CarbonImmutable::parse($previousDeparture)->subDay()->toDateString(),
                $unit->room_type_id,
                $unit->rate_plan_id,
            ));

            StayDatesChanged::dispatch(
                $unit->property_id,
                $unit->reservation_id,
                $unit->id,
                $previousArrival,
                $previousDeparture,
                $unit->arrival_date->toDateString(),
                $unit->departure_date->toDateString(),
            );

            return StayDatesResult::done($unit, $fee, $postsFee);
        });
    }
}
