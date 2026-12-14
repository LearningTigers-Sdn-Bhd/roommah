<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Reservations\Reservation;
use Brick\Math\BigDecimal;

/**
 * The payment schedule shown on the staff reservation page and the portal booking. Null without a schedule.
 */
final class PaymentScheduleCard
{
    public function __construct(private AgentPaymentSchedule $schedule) {}

    /**
     * @return array{deposit_percent: int, paid: string, left: string, stages: list<array{label: string, amount: string, due_at: string, status: string}>}|null
     */
    public function forReservation(Reservation $reservation): ?array
    {
        if ($reservation->deposit_due_at === null || $reservation->deposit_percent === null) {
            return null;
        }

        $totals = $this->schedule->totals($reservation);
        $proofSent = $reservation->paymentProofs()->submitted()->exists();

        return [
            'deposit_percent' => $reservation->deposit_percent,
            'paid' => $totals['paid'],
            'left' => (string) BigDecimal::max(BigDecimal::of($totals['total'])->minus($totals['paid']), BigDecimal::zero())->toScale(2),
            'stages' => array_map(fn (array $stage): array => [
                'label' => $this->schedule->label($stage['kind'], (int) $reservation->deposit_percent),
                'amount' => $stage['amount'],
                'due_at' => $stage['due_at']->toIso8601String(),
                'status' => match (true) {
                    $stage['paid'] => 'paid',
                    $proofSent => 'proof',
                    $stage['overdue'] => 'overdue',
                    default => 'due',
                },
            ], $this->schedule->stages($reservation, now()->toImmutable(), $totals)),
        ];
    }
}
