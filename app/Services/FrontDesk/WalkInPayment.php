<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\Reservations\BookingResult;
use App\Actions\Reservations\CreateBooking;
use App\Data\FrontDesk\WalkInPaymentData;
use App\Data\Reservations\NewBookingData;
use App\Data\Reservations\NewUnitData;
use App\Enums\Reservations\StayType;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Computes walk-in payment totals using the exact booking and CheckInCollection pipeline inside a rolled-back trial.
 */
final class WalkInPayment
{
    public const string REFUSAL_NIGHT_AUDIT_PENDING = 'night_audit_pending';

    public function __construct(
        private CreateBooking $createBooking,
        private CheckInCollection $collection,
        private CurrentBusinessDate $currentBusinessDate,
        private StayDay $stayDay,
    ) {}

    public function auditPendingRefusal(Property $property, NewBookingData $data): ?BookingResult
    {
        if (! array_any($data->units, static fn (NewUnitData $unit): bool => $unit->stayType === StayType::DayUse)) {
            return null;
        }

        $businessDate = $this->currentBusinessDate->date($property);

        return $businessDate !== null && $this->stayDay->isAuditPending($property, $businessDate)
            ? BookingResult::refused(self::REFUSAL_NIGHT_AUDIT_PENDING)
            : null;
    }

    public function preview(User $actor, Property $property, NewBookingData $data): WalkInPaymentData|BookingResult
    {
        $pending = $this->auditPendingRefusal($property, $data);

        if ($pending !== null) {
            return $pending;
        }

        $outcome = null;

        try {
            DB::transaction(function () use ($actor, $property, $data, &$outcome): void {
                $result = ($this->createBooking)($actor, $property, $data);

                $outcome = $result->isRefused() || $result->reservation === null
                    ? $result
                    : $this->forReservation($result->reservation);

                throw new RuntimeException('walk-in-trial-rollback');
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() !== 'walk-in-trial-rollback') {
                throw $exception;
            }
        }

        /** @var WalkInPaymentData|BookingResult $outcome */
        return $outcome;
    }

    public function forReservation(Reservation $reservation): WalkInPaymentData
    {
        $roomCharges = BigDecimal::zero();
        $deposit = BigDecimal::zero();
        $depositUnits = 0;
        $depositAmount = null;
        $hidden = false;
        $taxes = [];

        foreach ($reservation->units()->orderBy('id')->get() as $unit) {
            $collected = $this->collection->for($unit);
            $roomCharges = $roomCharges->plus($collected->billTotal);
            $hidden = $collected->billHidden;

            if ($collected->deposit !== null) {
                $depositUnits++;
                $depositAmount = $collected->deposit;
                $deposit = $deposit->plus($collected->deposit);
            }

            foreach ($collected->taxesHidden ? [] : $collected->taxes as $tax) {
                $row = $taxes[$tax['name']] ?? ['name' => $tax['name'], 'amount' => BigDecimal::zero(), 'exempt' => true];
                $taxes[$tax['name']] = [
                    'name' => $tax['name'],
                    'amount' => $row['amount']->plus($tax['amount']),
                    'exempt' => $row['exempt'] && $tax['exempt'],
                ];
            }
        }

        $taxRows = array_values(array_map(static fn (array $row): array => [
            'name' => $row['name'],
            'amount' => (string) $row['amount']->toScale(2),
            'exempt' => $row['exempt'],
        ], $taxes));

        $taxesTotal = array_reduce(
            $taxes,
            static fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['amount']),
            BigDecimal::zero(),
        );

        return new WalkInPaymentData(
            roomCharges: (string) $roomCharges->toScale(2),
            roomChargesHidden: $hidden,
            taxes: $taxRows,
            taxesTotal: (string) $taxesTotal->toScale(2),
            deposit: $depositUnits === 0 || $depositAmount === null ? null : [
                'amount' => (string) BigDecimal::of($depositAmount)->toScale(2),
                'units' => $depositUnits,
                'total' => (string) $deposit->toScale(2),
            ],
            totalWithRoomCharges: (string) ($hidden ? $taxesTotal->plus($deposit) : $roomCharges->plus($deposit))->toScale(2),
            totalWithoutRoomCharges: (string) $taxesTotal->plus($deposit)->toScale(2),
        );
    }

    public function total(WalkInPaymentData $payment, bool $collectRoomCharges, bool $collectDeposit): string
    {
        $rooms = $collectRoomCharges && ! $payment->roomChargesHidden;

        if ($collectDeposit && $payment->deposit !== null) {
            return $rooms ? $payment->totalWithRoomCharges : $payment->totalWithoutRoomCharges;
        }

        return $rooms ? $payment->roomCharges : $payment->taxesTotal;
    }
}
