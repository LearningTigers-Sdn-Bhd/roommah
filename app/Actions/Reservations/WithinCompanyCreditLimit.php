<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Reservations\ReservationCreditGuard;
use App\Support\Refusable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Runs a change to a booking and keeps a company under its credit limit. The change runs first, so the check
 * prices what the booking really costs; a refusal rolls it back. A change that adds no charges is never refused.
 */
final class WithinCompanyCreditLimit
{
    public function __construct(private ReservationCreditGuard $creditGuard) {}

    /**
     * @template TResult of Refusable
     *
     * @param  Closure(): TResult  $change
     * @return TResult|string The change's result, or the credit refusal code.
     */
    public function __invoke(User $actor, Reservation $reservation, ?string $overrideReason, string $action, Closure $change): object|string
    {
        try {
            return DB::transaction(function () use ($actor, $reservation, $overrideReason, $action, $change) {
                // Locks the company before the change, so two bookings cannot price against the same headroom.
                $before = $this->creditGuard->lockedLiability($reservation);
                $result = $change();

                if ($result->isRefused()) {
                    return $result;
                }

                $refusal = $this->creditGuard->checkIncrease($actor, $reservation, $before, $overrideReason, $action);

                return $refusal === null ? $result : throw new ReservationRefused(ReservationResult::refused($refusal));
            });
        } catch (ReservationRefused $refused) {
            return (string) $refused->result->refusal;
        }
    }
}
