<?php

declare(strict_types=1);

namespace App\Http\Controllers\Meals;

use App\Actions\Meals\SeedMealPeriods;
use App\Features\Meals;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Pennant\Feature;

/**
 * Turns Meals on or off for one property. Turning it on gives the property its default meal periods once. Turning it
 * off answers 404 to every Meals route and keeps all data.
 */
final class AdminMealsFeatureController extends Controller
{
    public function __invoke(Request $request, Property $property, SeedMealPeriods $seed): RedirectResponse
    {
        $active = $request->boolean('active');

        if ($active) {
            Feature::for($property)->activate(Meals::class);
            $seed($property);
        } else {
            Feature::for($property)->deactivate(Meals::class);
        }

        Toast::success($active
            ? __('Meals are on for :property.', ['property' => $property->name])
            : __('Meals are off for :property.', ['property' => $property->name]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
