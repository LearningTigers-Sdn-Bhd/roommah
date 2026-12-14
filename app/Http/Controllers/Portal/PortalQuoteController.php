<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePortalAccess;
use App\Http\Requests\Portal\PortalQuoteRequest;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Services\Portal\PortalQuote;
use Illuminate\Http\JsonResponse;

/**
 * JSON price and availability for the portal booking form.
 */
final class PortalQuoteController extends Controller
{
    public function __invoke(PortalQuoteRequest $request, Property $property, PortalQuote $quote): JsonResponse
    {
        $link = EnsurePortalAccess::link($request);
        abort_unless($link instanceof CompanyUser, 404);

        $priced = $quote->price($property, $link->company, $request->arrival(), $request->departure(), $request->lines());

        return is_string($priced)
            ? response()->json(['refusal' => $priced], 422)
            : response()->json($priced);
    }
}
