<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

final class OpenStayAccess
{
    public function __construct(private readonly StayAccess $access) {}

    public function __invoke(
        Property $property,
        #[SensitiveParameter] ?string $code,
        #[SensitiveParameter] ?string $email,
        #[SensitiveParameter] ?string $token,
    ): ?BookingPreCheckInToken {
        if ($token !== null) {
            return $code === null && $email === null && preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) === 1
                ? $this->redeem($property, hash('sha256', $token)) : null;
        }

        if ($code === null || $email === null) {
            return null;
        }

        $code = strtoupper(trim($code));
        $email = trim($email);
        if (preg_match('/\A[A-Z0-9]{1,12}\z/', $code) !== 1 || strlen($email) > 255
            || filter_var($email, FILTER_VALIDATE_EMAIL, FILTER_FLAG_EMAIL_UNICODE) === false) {
            return null;
        }

        // Guest merging locks guest before updating reservation; retry if it deadlocks with this stay-first transaction.
        return DB::transaction(fn () => $this->openWithBooker($property, $code, $email), attempts: 3);
    }

    private function redeem(Property $property, string $hash): ?BookingPreCheckInToken
    {
        return DB::transaction(function () use ($property, $hash): ?BookingPreCheckInToken {
            $grants = BookingPreCheckInToken::query()->where('property_id', $property->id)
                ->where('token_hash', $hash)->whereNull('redeemed_at')->unrevoked();
            $stayId = (clone $grants)->where('expires_at', '>', now())->value('reservation_unit_id');
            if ($stayId === null) {
                return null;
            }

            $stay = ReservationUnit::query()->where('property_id', $property->id)->whereIn('status', StayAccess::OPEN_STATUSES)
                ->whereKey($stayId)->lockForUpdate()->first();
            if ($stay === null) {
                return null;
            }

            $grant = $grants->forStay($stay)->lockForUpdate()->first();
            if ($grant === null || ! $this->access->enabled($property)) {
                return null;
            }

            $expiresAt = $this->access->expiresAt($property, $stay);
            $now = now();
            if ($grant->expires_at->lte($now) || $expiresAt->lte($now)) {
                return null;
            }

            $grant->update(['redeemed_at' => $now]);

            return $grant;
        });
    }

    private function openWithBooker(Property $property, #[SensitiveParameter] string $code, #[SensitiveParameter] string $email): ?BookingPreCheckInToken
    {
        $reservations = Reservation::query()->where('property_id', $property->id)->where('short_code', $code);
        $reservationId = (clone $reservations)->value('id');
        if ($reservationId === null) {
            return null;
        }

        $units = $this->manualUnits($property, $reservationId);
        $candidates = (clone $units)->pluck('id');
        if ($candidates->count() !== 1) {
            return null;
        }

        // Match FrontDesk's stay-first order. Re-read booking and booker under locks after identifying the stay.
        $stay = (clone $units)->whereKey($candidates->sole())->lockForUpdate()->first();
        if ($stay === null) {
            return null;
        }

        $reservation = $reservations->whereKey($reservationId)->lockForUpdate()->first();
        if ($reservation === null) {
            return null;
        }

        $trustedEmail = $this->access->bookerEmail($reservation, forUpdate: true);
        if ($trustedEmail === null || ! hash_equals(mb_strtolower($trustedEmail), mb_strtolower($email))
            || $units->pluck('id')->all() !== [$stay->id] || ! $this->access->enabled($property)) {
            return null;
        }

        $expiresAt = $this->access->expiresAt($property, $stay);
        $now = now();
        if ($expiresAt->lte($now)) {
            return null;
        }

        return BookingPreCheckInToken::query()->create([
            'property_id' => $property->id,
            'reservation_unit_id' => $stay->id,
            'token_hash' => hash('sha256', random_bytes(32)),
            'expires_at' => $expiresAt,
            'redeemed_at' => $now,
        ]);
    }

    /** @return Builder<ReservationUnit> */
    private function manualUnits(Property $property, int $reservationId): Builder
    {
        return ReservationUnit::query()->where('property_id', $property->id)->where('reservation_id', $reservationId)
            ->whereIn('status', StayAccess::OPEN_STATUSES)->orderBy('id')->limit(2);
    }
}
