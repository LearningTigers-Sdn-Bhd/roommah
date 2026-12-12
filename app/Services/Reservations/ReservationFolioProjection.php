<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;

/**
 * Single projected-money calculator shared by ReservationOverview, FolioTab, and BookingSummaryBuilder.
 * Combines posted ledger figures (ReservationMoney) with unposted scheduled charges (ScheduledFolioRows).
 */
final class ReservationFolioProjection
{
    public function __construct(
        private ReservationMoney $money,
        private ScheduledFolioRows $scheduledRows,
    ) {}

    /**
     * @return array{
     *     money: array{
     *         room_total: string,
     *         charged: string,
     *         scheduled_total: string,
     *         projected_total: string,
     *         paid: string,
     *         billed: string,
     *         balance: string,
     *         projected_balance: string,
     *         projection_incomplete: bool,
     *         projection_problems: list<array{code: string, message: string, unit_id: int|null, source_key: string|null}>,
     *     },
     *     projection: ScheduledProjection,
     * }
     */
    public function forReservation(Property $property, Reservation $reservation, ?ScheduledProjection $projection = null): array
    {
        $posted = $this->money->forReservations($property->id, [$reservation->id])[$reservation->id] ?? [
            'room_total' => '0.00',
            'charged' => '0.00',
            'paid' => '0.00',
            'billed' => '0.00',
            'balance' => '0.00',
        ];

        $projection ??= $this->scheduledRows->forReservation($property, $reservation);
        $scheduledTotal = $projection->total();
        $projectedTotal = (string) BigDecimal::of($posted['charged'])->plus($scheduledTotal)->toScale(2);
        $projectedBalance = (string) BigDecimal::of($projectedTotal)->minus($posted['paid'])->minus($posted['billed'])->toScale(2);

        return [
            'money' => [
                'room_total' => $posted['room_total'],
                'charged' => $posted['charged'],
                'scheduled_total' => $scheduledTotal,
                'projected_total' => $projectedTotal,
                'paid' => $posted['paid'],
                'billed' => $posted['billed'],
                'balance' => $posted['balance'],
                'projected_balance' => $projectedBalance,
                'projection_incomplete' => $projection->incomplete,
                'projection_problems' => $projection->problems,
            ],
            'projection' => $projection,
        ];
    }
}
