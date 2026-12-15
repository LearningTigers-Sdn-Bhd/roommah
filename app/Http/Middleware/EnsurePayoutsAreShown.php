<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Property\Property;
use App\Services\Commissions\PropertyPayouts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Payouts page is shown while a service is charged today, or once a voucher is visible.
 */
final class EnsurePayoutsAreShown
{
    public function __construct(private readonly PropertyPayouts $payouts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $property = $request->route('property');
        abort_unless($property instanceof Property && $this->payouts->isShown($property), 404);

        return $next($request);
    }
}
