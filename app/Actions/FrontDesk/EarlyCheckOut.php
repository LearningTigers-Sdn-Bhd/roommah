<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\FrontDesk\CheckOutDamageData;
use App\Enums\Reservations\UnitStatus;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\EarlyCheckOutRule;
use App\Services\Reservations\StayExtras;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Checks a CheckedIn unit out before its departure date in one atomic transaction:
 * posts pending night (unless leftYesterday), runs ProcessEarlyDeparture, then CheckOutAndRefund.
 */
final class EarlyCheckOut
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private ProcessEarlyDeparture $processEarlyDeparture,
        private CheckOutAndRefund $checkOutAndRefund,
        private EarlyCheckOutRule $earlyCheckOutRule,
        private PostPendingNight $postPendingNight,
        private StayExtras $stayExtras,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        bool $doNotCharge = false,
        ?string $reason = null,
        ?string $expectedFee = null,
        ?string $refundAmount = null,
        ?CheckOutCollectData $collect = null,
        ?string $idempotencyKey = null,
        bool $leftYesterday = false,
        ?CheckOutDamageData $damage = null,
    ): UnitStayResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $doNotCharge, $reason, $expectedFee, $refundAmount, $collect, $idempotencyKey, $leftYesterday, $damage): UnitStayResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

                if ($locked->status !== UnitStatus::CheckedIn) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
                }

                $property = $locked->property()->with('settings')->firstOrFail();
                $businessDate = $this->currentBusinessDate->date($property);

                if ($businessDate === null) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
                }

                $refusal = $this->earlyCheckOutRule->refusal($locked, $businessDate->toDateString(), $leftYesterday);

                if ($refusal !== null) {
                    return UnitStayResult::refused($refusal, $refusal === UnitStayResult::REFUSAL_NIGHT_AUDIT_PENDING ? [$businessDate->format('j M')] : []);
                }

                if ($leftYesterday && ! filled($reason)) {
                    return UnitStayResult::refused(UnitStayResult::REFUSAL_REASON_REQUIRED);
                }

                if (! $leftYesterday) {
                    ($this->postPendingNight)($actor, $locked);
                }

                $newDeparture = $this->earlyCheckOutRule->newDeparture($property, $businessDate, $leftYesterday);
                $oldDeparture = $locked->departure_date->toDateString();
                $shortened = ($this->processEarlyDeparture)($actor, $locked, $newDeparture, $doNotCharge, $reason, $expectedFee);

                if ($shortened->isRefused()) {
                    throw new UnitStayRefused(UnitStayResult::refused((string) $shortened->refusal));
                }

                $this->stayExtras->datesChanged($actor, $locked, $locked->arrival_date->toImmutable(), CarbonImmutable::parse($oldDeparture));

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.unit_dates_changed')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'old_departure' => $oldDeparture,
                        'new_departure' => $newDeparture->toDateString(),
                        'early_departure_fee' => $shortened->fee,
                        'waived' => $doNotCharge,
                        'reason' => filled($reason) ? trim((string) $reason) : null,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Unit departure shortened for early check-out');

                $result = ($this->checkOutAndRefund)($actor, $locked->refresh(), $refundAmount, $collect, $idempotencyKey, $damage);

                if ($result->isRefused()) {
                    throw new UnitStayRefused($result);
                }

                return $result;
            }, 3);
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        }
    }
}
