<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Features\Facilities;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

final class AdminFacilitiesFeatureController
{
    public function __invoke(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate(['active' => ['required', 'boolean']]);
        $active = (bool) $validated['active'];
        $feature = Feature::for($property);
        $active ? $feature->activate(Facilities::class) : $feature->deactivate(Facilities::class);
        Toast::success($active ? __('Facilities are on.') : __('Facilities are off.'));

        return to_route('admin.properties.show', ['property' => $property]);
    }
}
