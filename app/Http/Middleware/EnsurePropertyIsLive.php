<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps live-only property routes closed until the property status is Live.
 * Redirects browsers to the not-live notice page and returns 403 for JSON.
 */
final class EnsurePropertyIsLive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        if (! $property instanceof Property || $property->status === PropertyStatus::Live) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, __('This property is not live yet.'));
        }

        if ($request->routeIs('property.not-live')) {
            return $next($request);
        }

        return to_route('property.not-live', ['property' => $property->code]);
    }
}
