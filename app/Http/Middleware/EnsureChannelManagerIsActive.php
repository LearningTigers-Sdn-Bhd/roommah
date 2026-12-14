<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Features\ChannelManager;
use App\Models\Property\Property;
use Closure;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 to every channel route while the property's ChannelManager feature is off, so a property that does not
 * sell on the OTAs never sees the pages.
 */
final class EnsureChannelManagerIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');

        abort_unless($property instanceof Property && Feature::for($property)->active(ChannelManager::class), 404);

        return $next($request);
    }
}
