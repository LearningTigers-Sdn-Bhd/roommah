<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\Packages;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to every Packages staff route while the property's Packages feature is off.
 */
final class EnsurePackagesAreActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(Packages::class), 404);

        return $next($request);
    }
}
