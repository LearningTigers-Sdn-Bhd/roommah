<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;

/**
 * Turns the Transportation modes on or off for one property. An empty list turns the feature off. Turning a mode off
 * answers 404 to its routes and keeps all its data.
 */
final class AdminTransportationFeatureController extends Controller
{
    public function __invoke(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'modes' => ['present', 'array'],
            'modes.*' => ['string', 'distinct', Rule::enum(TransportMode::class)],
        ]);

        /** @var list<string> $modes */
        $modes = array_values($validated['modes']);

        $modes === []
            ? Feature::for($property)->deactivate(Transportation::class)
            : Feature::for($property)->activate(Transportation::class, $modes);

        Toast::success($modes === []
            ? __('Transportation is off for :property.', ['property' => $property->name])
            : __('Transportation is on for :property.', ['property' => $property->name]));

        return to_route('admin.properties.show', ['property' => $property->code]);
    }
}
