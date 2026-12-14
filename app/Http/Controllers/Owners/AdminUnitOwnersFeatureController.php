<?php

declare(strict_types=1);

namespace App\Http\Controllers\Owners;

use App\Features\UnitOwners;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * Turns unit owners on or off for one property. Turning it off answers 404 to every owner route and keeps all data.
 */
final class AdminUnitOwnersFeatureController extends Controller
{
    public function __invoke(Request $request, Property $property): RedirectResponse
    {
        $active = $request->boolean('active');

        $active
            ? Feature::for($property)->activate(UnitOwners::class)
            : Feature::for($property)->deactivate(UnitOwners::class);

        Toast::success($active
            ? __('Unit owners are on for :property.', ['property' => $property->name])
            : __('Unit owners are off for :property.', ['property' => $property->name]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
