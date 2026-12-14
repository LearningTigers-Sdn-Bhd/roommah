<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Catalogues\RoomRevenuePolicyStep;
use App\Models\Reservations\ReservationCancellationTerm;
use App\Models\Reservations\ReservationCancellationTermStep;

/**
 * The cancellation policy that applies to a reservation: the terms it saved when an online guest booked, otherwise the
 * property's live `CANCEL` policy. Saved terms come back as an unsaved `RoomRevenuePolicy`, so `PolicyChargeCalculator`
 * and `PostUnitPolicyFee` read them like any other policy.
 */
final class CancellationPolicy
{
    public function forReservation(int $propertyId, int $reservationId): ?RoomRevenuePolicy
    {
        $terms = ReservationCancellationTerm::query()
            ->with('steps')
            ->where('property_id', $propertyId)
            ->where('reservation_id', $reservationId)
            ->first();

        if ($terms === null) {
            return RoomRevenuePolicy::query()
                ->with('steps')
                ->where('property_id', $propertyId)
                ->where('code', SystemTransactionCode::CancellationRevenue->value)
                ->first();
        }

        $policy = (new RoomRevenuePolicy)->forceFill([
            'property_id' => $propertyId,
            'code' => SystemTransactionCode::CancellationRevenue,
            'charge_mode' => $terms->charge_mode,
            'amount' => $terms->amount,
            'percent' => $terms->percent,
            'percent_basis' => $terms->percent_basis,
            'applies_to' => $terms->applies_to,
            'text_en' => $terms->text_en,
            'text_ms' => $terms->text_ms,
        ]);

        return $policy->setRelation('steps', $terms->steps->map(static fn (ReservationCancellationTermStep $step): RoomRevenuePolicyStep => (new RoomRevenuePolicyStep)->forceFill([
            'days_before' => $step->days_before,
            'amount' => $step->amount,
            'percent' => $step->percent,
        ]))->values());
    }
}
