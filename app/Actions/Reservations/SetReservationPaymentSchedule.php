<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Services\Companies\AgentPaymentTerms;
use App\Services\Reservations\AgentPaymentSchedule;
use Carbon\CarbonImmutable;

/**
 * Gives a reservation its agent payment deadlines when its company pays per booking. A reservation that has
 * deadlines keeps them, so a later change of terms never moves a promise.
 */
final class SetReservationPaymentSchedule
{
    public function __construct(
        private AgentPaymentTerms $terms,
        private AgentPaymentSchedule $schedule,
    ) {}

    public function __invoke(Reservation $reservation, ?CarbonImmutable $bookedAt = null): bool
    {
        if ($reservation->deposit_due_at !== null || $reservation->company_id === null) {
            return false;
        }

        $reservation->loadMissing(['company', 'property.settings']);
        $settings = $reservation->property->settings;
        $terms = $settings === null || $reservation->company === null
            ? null
            : $this->terms->for($reservation->company, $settings);
        $arrival = $reservation->units()
            ->whereIn('status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->min('arrival_date');

        if ($terms === null || $arrival === null) {
            return false;
        }

        $deadlines = $this->schedule->deadlines(
            $terms,
            $bookedAt ?? now()->toImmutable(),
            CarbonImmutable::parse((string) $arrival),
            $settings->time_zone,
            (string) $settings->check_in_time,
        );

        $reservation->forceFill($deadlines)->save();

        return true;
    }
}
