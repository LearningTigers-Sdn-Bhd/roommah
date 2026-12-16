<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Availability\Contracts\OccupancySource;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Guests\Contracts\GuestMergeRepoint;
use App\Services\Guests\Contracts\GuestPrivacyGuard;
use App\Services\Guests\Contracts\GuestStayHistory;
use App\Services\Meals\MealCounts;
use App\Services\Reservations\Contracts\ReservationMeals;
use App\Services\Reservations\ReservationGuestMergeRepoint;
use App\Services\Reservations\ReservationGuestPrivacyGuard;
use App\Services\Reservations\ReservationGuestStayHistory;
use App\Services\Reservations\ReservationOccupancySource;
use App\Services\Reservations\ReservationStayLedgerRepository;
use Illuminate\Support\ServiceProvider;

/** Reservations supply the contracts that lower modules (availability, folio, guests) depend on. */
final class ReservationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReservationMeals::class, MealCounts::class);
        $this->app->bind(OccupancySource::class, ReservationOccupancySource::class);
        $this->app->bind(StayLedgerRepository::class, ReservationStayLedgerRepository::class);
        $this->app->bind(GuestPrivacyGuard::class, ReservationGuestPrivacyGuard::class);
        $this->app->bind(GuestMergeRepoint::class, ReservationGuestMergeRepoint::class);
        $this->app->bind(GuestStayHistory::class, ReservationGuestStayHistory::class);
    }
}
