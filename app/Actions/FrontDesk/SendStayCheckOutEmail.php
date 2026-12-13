<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Enums\Notifications\MailActorType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use App\Notifications\FrontDesk\StayCheckedOutThanksNotification;
use App\Services\Notifications\MailActorResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Sends a single thank-you email to the checked-out stay's primary guest (or booker fallback).
 * Prevents duplicate sends per property and unit, and skips if the stay is no longer CheckedOut.
 */
final class SendStayCheckOutEmail
{
    public function __invoke(int $propertyId, int $reservationUnitId): void
    {
        $stay = ReservationUnit::query()
            ->where('property_id', $propertyId)
            ->with(['property.settings', 'reservation.booker', 'guests' => static fn ($q) => $q->where('is_primary', true)->with('guest')])
            ->find($reservationUnitId);

        if ($stay === null || $stay->status !== UnitStatus::CheckedOut) {
            return;
        }

        $primary = $stay->guests->first();
        $guest = $primary !== null ? $primary->guest : $stay->reservation->booker;

        if (blank($guest->email)) {
            return;
        }

        $dedupeKey = sprintf('checkout-email:%d:%d', $propertyId, $reservationUnitId);

        if (! Cache::add($dedupeKey, true, now()->addDays(7))) {
            return;
        }

        $timeZone = $stay->property->settings->time_zone ?? (string) config('app.timezone');
        $firstName = Str::of($guest->full_name)->trim()->before(' ')->toString();

        Context::scope(
            static fn () => Notification::route('mail', (string) $guest->email)->notify(
                new StayCheckedOutThanksNotification(
                    propertyName: $stay->property->name,
                    guestFirstName: $firstName !== '' ? $firstName : (string) __('guest'),
                    reference: $stay->reservation->reference,
                    arrivalDate: $stay->arrival_date->toDateString(),
                    departureDate: ($stay->checked_out_at ?? now())->setTimezone($timeZone)->toDateString(),
                ),
            ),
            hidden: [MailActorResolver::CONTEXT_KEY => [
                'type' => MailActorType::System->value,
                'user_id' => null,
                'property_id' => $stay->property_id,
            ]],
        );
    }
}
