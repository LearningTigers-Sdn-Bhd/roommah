<?php

declare(strict_types=1);

use App\Features\AiAssistant;
use App\Features\WalkInBooking;
use App\Http\Middleware\EnsureBedsAreActive;
use App\Http\Middleware\EnsureBookingEngineIsActive;
use App\Http\Middleware\EnsureChannelManagerIsActive;
use App\Http\Middleware\EnsureDoorLocksAreActive;
use App\Http\Middleware\EnsureEInvoicingIsActive;
use App\Http\Middleware\EnsureFacilitiesAreActive;
use App\Http\Middleware\EnsureMealsAreActive;
use App\Http\Middleware\EnsurePackagesAreActive;
use App\Http\Middleware\EnsureSelfCheckInIsActive;
use App\Http\Middleware\EnsureTransportationIsActive;
use App\Http\Middleware\EnsureUnitOwnersAreActive;
use App\Http\Middleware\RequirePropertyFeature;
use Illuminate\Routing\Router;

test('property feature route groups keep their access checks on every endpoint', function (): void {
    $guards = [
        EnsureChannelManagerIsActive::class => ['admin.properties.channels.', 'channels.'],
        EnsureBookingEngineIsActive::class => ['settings.booking-website.'],
        EnsureBedsAreActive::class => ['rooms.rooms.beds.'],
        EnsureUnitOwnersAreActive::class => ['finance.owner-statements.', 'finance.property-costs.', 'settings.unit-owners.'],
        EnsureFacilitiesAreActive::class => ['settings.activities.', 'settings.facilities.', 'events.', 'facility-bookings.', 'facilities.', 'activities.'],
        EnsureMealsAreActive::class => ['reports.meal-counts', 'settings.meal-periods.'],
        EnsurePackagesAreActive::class => ['packages.'],
        EnsureEInvoicingIsActive::class => ['finance.e-invoices.'],
        EnsureDoorLocksAreActive::class => ['self-check-in.pin', 'property.settings.door-locks.', 'reservations.units.door-locks.'],
        EnsureSelfCheckInIsActive::class => ['self-check-in.', 'ai-assistant.lobby.', 'ai-assistant.stay.', 'property.settings.self-check-in.', 'reservations.units.self-check-in.'],
        EnsureTransportationIsActive::class.':boat' => ['boats.'],
        EnsureTransportationIsActive::class.':road' => ['transfers.'],
        RequirePropertyFeature::class.':'.AiAssistant::class => ['ai-assistant.inbox.', 'ai-assistant.settings.', 'ai-assistant.lobby.', 'ai-assistant.stay.'],
        RequirePropertyFeature::class.':'.WalkInBooking::class => ['self-check-in.walk-in.'],
    ];
    $router = app(Router::class);
    $checked = [];
    foreach ($router->getRoutes() as $route) {
        $name = $route->getName();
        // The platform must still be able to turn channel management back on.
        if ($name === null || $name === 'admin.properties.channels.feature') {
            continue;
        }
        foreach ($guards as $guard => $prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    expect(in_array($guard, $router->gatherRouteMiddleware($route), true))->toBeTrue($name.' must use '.$guard);
                    $checked[$prefix] = true;
                }
            }
        }
    }
    expect(array_diff(array_merge(...array_values($guards)), array_keys($checked)))->toBeEmpty();
});
