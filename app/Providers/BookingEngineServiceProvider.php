<?php

declare(strict_types=1);

namespace App\Providers;

use App\Integrations\Curlec\CurlecGateway;
use App\Integrations\Curlec\HttpCurlecGateway;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\NearbyPlace;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Services\Availability\Contracts\HoldSource;
use App\Services\BookingEngine\HeldUnits;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

/**
 * Connects checkout to Curlec and the shared availability contract.
 */
final class BookingEngineServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CurlecGateway::class, HttpCurlecGateway::class);

        $this->app->bind(HoldSource::class, HeldUnits::class);
    }

    public function boot(): void
    {
        Relation::morphMap([
            'booking_client' => BookingClient::class,
            'nearby_place' => NearbyPlace::class,
            'property_booking_site' => PropertyBookingSite::class,
        ]);
    }
}
