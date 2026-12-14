<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to Transportation staff routes while the property uses no mode, or not the named mode
 * (`transportation:boat`). A `{mode}` route parameter must be a mode the property uses.
 */
final class EnsureTransportationIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property, 404);

        $modes = Transportation::modes($property);
        $required = $mode === null ? null : TransportMode::tryFrom($mode);

        abort_if($modes === [] || ($mode !== null && ($required === null || ! in_array($required, $modes, true))), 404);

        $routeMode = $request->route('mode');
        $routeMode = $routeMode instanceof TransportMode ? $routeMode : (is_string($routeMode) ? TransportMode::tryFrom($routeMode) : null);

        abort_if($request->route('mode') !== null && ($routeMode === null || ! in_array($routeMode, $modes, true)), 404);

        return $next($request);
    }
}
