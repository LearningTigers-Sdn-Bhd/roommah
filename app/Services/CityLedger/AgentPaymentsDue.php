<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Reservations\AgentPaymentSchedule;
use Carbon\CarbonImmutable;

/**
 * Bookings that still owe a stage of their payment schedule, overdue first, for the desk to follow up.
 */
final class AgentPaymentsDue
{
    public function __construct(private AgentPaymentSchedule $schedule) {}

    /**
     * shortcut: each open booking is priced one at a time; paginate once a property holds hundreds of them.
     *
     * @return list<array{reservation_id: int, reference: string, company: string, arrival: string, stage: string, amount_due: string, due_at: string, overdue: bool}>
     */
    public function forProperty(Property $property): array
    {
        $now = now()->toImmutable();
        $rows = [];

        $reservations = Reservation::query()
            ->where('property_id', $property->id)
            ->agentPaymentsOpen()
            ->with(['company:id,name', 'property.settings'])
            ->withMin(['units as first_arrival' => static fn ($units) => $units->whereIn('status', UnitStatus::holdingInventory())], 'arrival_date')
            ->orderBy('deposit_due_at')
            ->get();

        foreach ($reservations as $reservation) {
            $arrival = $reservation->getAttribute('first_arrival');
            $next = is_string($arrival) ? $this->schedule->nextDue($reservation, $now) : null;

            if ($next === null) {
                continue;
            }

            $rows[] = [
                'reservation_id' => $reservation->id,
                'reference' => $reservation->reference,
                'company' => $reservation->company->name ?? '',
                'arrival' => CarbonImmutable::parse($arrival)->toDateString(),
                'stage' => $this->schedule->label($next['kind'], (int) $reservation->deposit_percent),
                'amount_due' => $next['amount_due'],
                'due_at' => $next['due_at']->toIso8601String(),
                'overdue' => $next['overdue'],
            ];
        }

        usort($rows, static fn (array $first, array $second): int => [! $first['overdue'], $first['due_at']] <=> [! $second['overdue'], $second['due_at']]);

        return $rows;
    }
}
