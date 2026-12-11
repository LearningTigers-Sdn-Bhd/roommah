<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\SetPropertyAmenity;
use App\Data\Platform\AmenityPickerData;
use App\Enums\Platform\AmenityType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\SetPropertyAmenityRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyAmenityController extends Controller
{
    public function index(Property $property): Response
    {
        return Inertia::render('property/settings/amenities', [
            'amenities' => AmenityPickerData::forType(AmenityType::Property, $property->amenities()->get()),
        ]);
    }

    /**
     * A switch on the amenities page saves one amenity at once.
     */
    public function update(
        SetPropertyAmenityRequest $request,
        Property $property,
        SetPropertyAmenity $setPropertyAmenity,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $changed = $setPropertyAmenity(
            $actor,
            $property,
            $request->integer('amenity_id'),
            $request->boolean('active'),
        );

        if ($changed) {
            Toast::success(__('Amenity saved.'));
        }

        return back(fallback: route('property.settings.amenities.index', ['property' => $property->code]));
    }
}
