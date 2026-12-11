<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdatePropertyProfile;
use App\Data\Property\AdminPropertyDetailData;
use App\Data\Property\PropertyMediaData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdatePropertyProfileRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Property\SettingsLock;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final class PropertyProfileController extends Controller
{
    public function edit(Property $property, SettingsLock $settingsLock): Response
    {
        $logo = $property->getFirstMedia(Property::LOGO);

        return Inertia::render('property/settings/profile', [
            'property' => AdminPropertyDetailData::fromProperty($property),
            'countryLocked' => $settingsLock->locksCoreSettings($property),
            'logo' => $logo instanceof Media
                ? PropertyMediaData::fromMedia($logo, route('property.logo', ['property' => $property->code]))
                : null,
        ]);
    }

    public function update(
        UpdatePropertyProfileRequest $request,
        Property $property,
        UpdatePropertyProfile $updateProfile,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $updateProfile($actor, $property, $request->validated());

        Toast::success(__('Property profile saved.'));

        return to_route('property.settings.profile', ['property' => $property->code]);
    }
}
