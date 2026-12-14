<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\BookingEngine;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Settings > Booking website answers 404 while the property's Booking engine flag is off, and for a suspended property.
 */
final class EnsureBookingEngineIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless(
            $property instanceof Property
                && $property->suspended_at === null
                && Feature::for($property)->active(BookingEngine::class),
            404,
        );

        return $next($request);
    }
}
