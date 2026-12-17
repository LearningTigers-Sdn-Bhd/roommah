<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

final class RequirePropertyFeature
{
    /** @param Closure(Request): Response $next
     * @param  class-string  $feature
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property && Feature::for($property)->active($feature), 404);

        return $next($request);
    }
}
