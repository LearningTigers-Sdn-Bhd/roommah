<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostDayUseBlock;
use App\Data\FrontDesk\CheckOutCollectData;
use App\Data\FrontDesk\CheckOutDamageData;
use App\Enums\Reservations\StayType;
use App\Events\FrontDesk\StayDatesChanged;
use App\Events\Reservations\ReservationChanged;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\CheckOutAsDayUseQuote;
use App\Services\FrontDesk\UnpostedAddOnsAfter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Converts a same-day CheckedIn overnight room stay into a DayUse block, posts it, settles, and checks out atomically.
 */
final class CheckOutAsDayUse
{
    public function __construct(
        private CheckOutAsDayUseQuote $quote,
        private PostDayUseBlock $postDayUseBlock,
        private CheckOutAndRefund $checkOutAndRefund,
        private UnpostedAddOnsAfter $unpostedAddOnsAfter,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        ?string $start = null,
        ?string $end = null,
        ?string $amount = null,
        ?string $reason = null,
        ?string $refundAmount = null,
        ?CheckOutCollectData $collect = null,
        ?string $idempotencyKey = null,
        ?CheckOutDamageData $damage = null,
        ?int $ratePlanId = null,
        bool $noPlan = false,
    ): UnitStayResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $start, $end, $amount, $reason, $refundAmount, $collect, $idempotencyKey, $damage, $ratePlanId, $noPlan): UnitStayResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);
                $quote = $this->quote->quote($locked, $start, $end, $amount, $ratePlanId, $noPlan);

                if ($quote->refusal !== null) {
                    return UnitStayResult::refused($quote->refusal);
                }

                $night = $locked->nights()->whereDate('date', (string) $quote->date)->first();
                $roomId = $night?->room_id;
                $oldArrival = $locked->arrival_date->toDateString();
                $oldDeparture = $locked->departure_date->toDateString();

                $locked->nights()->delete();
                $this->unpostedAddOnsAfter->query($locked, $locked->arrival_date)->delete();
                $locked->forceFill([
                    'stay_type' => StayType::DayUse,
                    'departure_date' => $locked->arrival_date,
                    'arrival_time' => $quote->start,
                    'departure_time' => $quote->blockEnd,
                    'rate_plan_id' => $quote->ratePlanId ?? $locked->rate_plan_id,
                ])->save();

                $locked->dayUse()->create([
                    'date' => $quote->date,
                    'room_id' => $roomId,
                    'starts_at' => $quote->start,
                    'ends_at' => $quote->blockEnd,
                    'hours' => $quote->hours,
                    'amount' => $quote->amount,
                    'override_amount' => $quote->overrideAmount,
                ]);

                $posted = ($this->postDayUseBlock)($actor, $locked, (string) $quote->date);

                if ($posted->isRefused()) {
                    throw new UnitStayRefused(UnitStayResult::refused((string) $posted->refusal));
                }

                $result = ($this->checkOutAndRefund)($actor, $locked, $refundAmount, $collect, $idempotencyKey, $damage);

                if ($result->isRefused()) {
                    throw new UnitStayRefused($result);
                }

                event(new ReservationChanged(
                    $locked->property_id,
                    $oldArrival,
                    CarbonImmutable::parse($oldDeparture)->subDay()->toDateString(),
                    $locked->room_type_id,
                    $locked->rate_plan_id,
                ));

                StayDatesChanged::dispatch(
                    $locked->property_id,
                    $locked->reservation_id,
                    $locked->id,
                    $oldArrival,
                    $oldDeparture,
                    $locked->arrival_date->toDateString(),
                    $locked->departure_date->toDateString(),
                );

                activity()
                    ->performedOn($locked->reservation)
                    ->causedBy($actor)
                    ->event('reservation.unit_checked_out_as_day_use')
                    ->withProperties([
                        'property_id' => $locked->property_id,
                        'reservation_unit_id' => $locked->id,
                        'business_date' => $quote->date,
                        'old' => ['arrival_date' => $oldArrival, 'departure_date' => $oldDeparture],
                        'room_id' => $roomId,
                        'hours' => $quote->hours,
                        'amount' => $quote->amount,
                        'reason' => filled($reason) ? trim((string) $reason) : null,
                    ])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Unit checked out as day use');

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return $refused->result;
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23P01') {
                return UnitStayResult::refused(UnitStayResult::REFUSAL_NOT_AVAILABLE);
            }

            throw $exception;
        }
    }
}
