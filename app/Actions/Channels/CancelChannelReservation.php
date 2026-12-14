<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Actions\FrontDesk\CancelUnits;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Channels\ChannelRevisionRefused;

/**
 * Cancels all live units of a reservation on an OTA cancellation revision without charging a cancellation fee.
 */
final class CancelChannelReservation
{
    public function __construct(private CancelUnits $cancelUnits) {}

    /**
     * @throws ChannelRevisionRefused
     */
    public function __invoke(User $actor, Reservation $reservation, string $channelName): void
    {
        $ids = array_values(
            $reservation->units()
                ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn])
                ->get()
                ->map(static fn (ReservationUnit $unit): int => $unit->id)
                ->all(),
        );

        if ($ids === []) {
            return;
        }

        $result = ($this->cancelUnits)(
            $actor,
            $reservation,
            $ids,
            doNotCharge: true,
            reason: __('Cancelled on :channel', ['channel' => $channelName]),
        );

        if ($result->isRefused()) {
            throw new ChannelRevisionRefused(__('Roommah could not cancel a room (:code).', ['code' => $result->refusal]));
        }
    }
}
