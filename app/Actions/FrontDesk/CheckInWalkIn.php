<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\CreateBooking;
use App\Data\FrontDesk\CollectNowData;
use App\Data\FrontDesk\WalkInCollectData;
use App\Data\Reservations\NewBookingData;
use App\Enums\Reservations\StayType;
use App\Models\Payments\Payment;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\WalkInPayment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Books a walk-in reservation, verifies expected payment total, and checks in each unit atomically.
 */
final class CheckInWalkIn
{
    public function __construct(
        private CreateBooking $createBooking,
        private WalkInPayment $walkInPayment,
        private CheckInAndCollect $checkInAndCollect,
    ) {}

    public function __invoke(
        User $actor,
        Property $property,
        NewBookingData $data,
        ?WalkInCollectData $collect = null,
        bool $withoutCard = false,
    ): WalkInResult {
        try {
            $pending = $this->walkInPayment->auditPendingRefusal($property, $data);

            if ($pending !== null) {
                return WalkInResult::bookingRefused($pending);
            }

            return DB::transaction(function () use ($actor, $property, $data, $collect, $withoutCard): WalkInResult {
                $booking = ($this->createBooking)($actor, $property, $data);

                if ($booking->isRefused() || $booking->reservation === null) {
                    return WalkInResult::bookingRefused($booking);
                }

                $reservation = $booking->reservation;

                if ($collect !== null && ! $this->totalMatches($reservation, $collect)) {
                    throw new WalkInAmountChanged;
                }

                $key = (string) Str::uuid();
                $units = [];
                $collected = BigDecimal::zero();

                foreach ($reservation->units()->orderBy('id')->get() as $unit) {
                    /** @var ReservationUnit $unit */
                    $result = ($this->checkInAndCollect)(
                        $actor,
                        $unit,
                        null,
                        $withoutCard,
                        null,
                        $collect === null ? null : new CollectNowData(
                            taxes: true,
                            deposit: $collect->deposit,
                            paymentMethodId: $collect->paymentMethodId,
                            reference: $collect->reference,
                            idempotencyKey: $key.':'.$unit->id,
                            roomCharges: $collect->roomCharges,
                        ),
                        $this->startedAt($unit, $property),
                    );

                    $paid = array_reduce(
                        $result->payments,
                        static fn (BigDecimal $sum, Payment $payment): BigDecimal => $sum->plus((string) $payment->amount),
                        BigDecimal::zero(),
                    );
                    $refusal = $result->stay->refusal ?? $result->paymentRefusal;
                    $collected = $collected->plus($paid);
                    $units[] = new WalkInUnitResult(
                        $unit->id,
                        $this->label($unit, count($units)),
                        $refusal,
                        $result->stay->refusal === null && $result->paymentRefusal !== null,
                        (string) $paid->toScale(2),
                    );
                }

                $done = count(array_filter($units, static fn (WalkInUnitResult $unit): bool => $unit->isCheckedIn()));

                activity()
                    ->performedOn($reservation)
                    ->causedBy($actor)
                    ->event('reservation.walk_in')
                    ->withProperties([
                        'property_id' => $property->id,
                        'units' => count($units),
                        'checked_in' => $done,
                        'collected' => (string) $collected->toScale(2),
                    ])
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })
                    ->log('Walk-in checked in');

                return WalkInResult::done($reservation->fresh() ?? $reservation, $units, (string) $collected->toScale(2));
            });
        } catch (WalkInAmountChanged) {
            return WalkInResult::amountChanged();
        } catch (WalkInUnitRefused $refused) {
            return WalkInResult::unitRefused($refused->unit);
        }
    }

    private function startedAt(ReservationUnit $unit, Property $property): ?CarbonImmutable
    {
        if ($unit->stay_type !== StayType::DayUse) {
            return null;
        }

        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $start = CarbonImmutable::parse($unit->arrival_date->toDateString().' '.$unit->arrival_time, $timeZone);

        return $start->isBefore(CarbonImmutable::now($timeZone)) ? $start : null;
    }

    private function totalMatches(Reservation $reservation, WalkInCollectData $collect): bool
    {
        $total = $this->walkInPayment->total(
            $this->walkInPayment->forReservation($reservation),
            $collect->roomCharges,
            $collect->deposit,
        );

        return $collect->expectedTotal !== '' && BigDecimal::of($total)->isEqualTo($collect->expectedTotal);
    }

    private function label(ReservationUnit $unit, int $position): string
    {
        $night = $unit->nights()->with(['room', 'bed'])->orderBy('date')->first();

        return match (true) {
            $night?->room !== null => __('Room :number', ['number' => $night->room->number]),
            $night?->bed !== null => $night->bed->label,
            default => __('Unit :number', ['number' => $position + 1]),
        };
    }
}
