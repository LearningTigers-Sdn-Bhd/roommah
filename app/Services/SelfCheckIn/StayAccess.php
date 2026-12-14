<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Enums\Property\PropertyStatus;
use App\Enums\Reservations\UnitStatus;
use App\Features\SelfCheckIn;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

final class StayAccess
{
    public const array OPEN_STATUSES = [UnitStatus::Confirmed, UnitStatus::CheckedIn];

    public function __construct(private readonly PropertyToday $today) {}

    public function enabled(Property $property): bool
    {
        return Property::query()->whereKey($property->id)->where('status', PropertyStatus::Live)->exists()
            && Feature::for($property)->active(SelfCheckIn::class);
    }

    /** For writes, call inside the same transaction as the state change. */
    public function resolve(Property $property, int $grantId, bool $forUpdate = false): ?ReservationUnit
    {
        return $this->resolveGrant($property, $grantId, redeemed: true, forUpdate: $forUpdate);
    }

    public function pendingLink(Property $property, int $grantId): ?ReservationUnit
    {
        return $this->resolveGrant($property, $grantId, redeemed: false, forUpdate: false);
    }

    public function expiresAt(Property $property, ReservationUnit $stay): CarbonImmutable
    {
        $nextDay = $stay->departure_date->addDay()->toDateString();

        return CarbonImmutable::parse($nextDay, $this->today->now($property)->getTimezone())->utc();
    }

    public function bookerEmail(Reservation $reservation, bool $forUpdate = false): ?string
    {
        $guest = Guest::query()->where('property_id', $reservation->property_id)
            ->notMerged()->whereNull('anonymized_at')->whereKey($reservation->booker_guest_id);
        $email = ($forUpdate ? $guest->lockForUpdate() : $guest)->value('email');

        if (! is_string($email)) {
            return null;
        }

        $email = trim($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) !== false ? $email : null;
    }

    private function resolveGrant(Property $property, int $grantId, bool $redeemed, bool $forUpdate): ?ReservationUnit
    {
        $grant = BookingPreCheckInToken::query()->where('property_id', $property->id)->whereKey($grantId)->unrevoked();
        if ($redeemed) {
            $grant->whereNotNull('redeemed_at');
        } else {
            $grant->whereNull('redeemed_at');
        }
        $stay = ReservationUnit::query()->where('property_id', $property->id)->whereIn('status', self::OPEN_STATUSES);

        if ($forUpdate) {
            $stayId = (clone $grant)->value('reservation_unit_id');
            if ($stayId === null) {
                return null;
            }

            // Check the grant again after the stay lock; rotation, revocation and redemption use this order.
            $unit = $stay->whereKey($stayId)->lockForUpdate()->first();
            $current = $unit === null ? null : $grant->forStay($unit)->lockForUpdate()->first();
            if ($current === null || $current->expires_at->lte(now())) {
                return null;
            }
        } else {
            $unit = $stay->whereIn('id', $grant->where('expires_at', '>', now())->select('reservation_unit_id'))->first();
        }

        return $unit !== null && $this->enabled($property) && $this->expiresAt($property, $unit)->gt(now()) ? $unit : null;
    }
}
