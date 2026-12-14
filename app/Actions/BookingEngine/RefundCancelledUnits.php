<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Actions\Payments\RequestOnlineRefund;
use App\Data\BookingEngine\CancelledUnitsRefundResult;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BookingEngine\CancelledUnitRefund;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;

/**
 * Ask Curlec to give back what the units just cancelled leave as credit: one refund for each Curlec payment, with one
 * part for each unit, so a group pays one Curlec fee. The caller holds the transaction, so a refusal rolls the cancel
 * back too. With no Curlec money nothing is written. A null actor is the guest.
 */
final class RefundCancelledUnits
{
    public function __construct(
        private CancelledUnitRefund $cancelledUnitRefund,
        private RequestOnlineRefund $requestOnlineRefund,
    ) {}

    /**
     * @param  list<int>  $unitIds
     */
    public function __invoke(?User $actor, Reservation $reservation, array $unitIds, ?string $reason = null): CancelledUnitsRefundResult
    {
        $units = ReservationUnit::query()
            ->where('reservation_id', $reservation->id)
            ->whereIn('id', $unitIds)
            ->orderBy('id')
            ->get();
        $byPayment = [];

        foreach ($units as $unit) {
            foreach ($this->cancelledUnitRefund->for($unit)->parts as $part) {
                $byPayment[$part['gatewayPayment']->id][] = $part;
            }
        }

        if ($byPayment === []) {
            return CancelledUnitsRefundResult::requested('0.00');
        }

        $base = 'cancel:'.Str::uuid()->toString();
        $total = BigDecimal::zero();

        foreach ($byPayment as $gatewayPaymentId => $parts) {
            $amount = array_reduce(
                $parts,
                static fn (BigDecimal $sum, array $part): BigDecimal => $sum->plus($part['amount']),
                BigDecimal::zero(),
            );
            $result = ($this->requestOnlineRefund)(
                $actor,
                $parts[0]['gatewayPayment'],
                array_map(static fn (array $part): array => ['payment' => $part['payment'], 'amount' => $part['amount']], $parts),
                (string) $amount->toScale(2),
                $base.':'.$gatewayPaymentId,
                $reason,
            );

            if ($result->isRefused()) {
                return CancelledUnitsRefundResult::refused((string) $result->refusal);
            }

            $total = $total->plus($amount);
        }

        return CancelledUnitsRefundResult::requested((string) $total->toScale(2));
    }
}
