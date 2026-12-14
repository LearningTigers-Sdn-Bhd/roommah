<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Property\PropertyStatus;
use App\Features\SelfCheckIn;
use App\Http\Responses\StayAccessRefusal;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

final class EnsureSelfCheckInIsActive
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        if (! $property instanceof Property || $property->status !== PropertyStatus::Live || ! Feature::for($property)->active(SelfCheckIn::class)) {
            if ($request->routeIs('self-check-in.access')) {
                return StayAccessRefusal::response();
            }

            abort(404);
        }

        return $next($request);
    }
}
