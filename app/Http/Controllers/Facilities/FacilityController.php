<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\SaveFacility;
use App\Actions\Facilities\SetFacilityActive;
use App\Data\Facilities\FacilityData;
use App\Enums\Facilities\FacilityKind;
use App\Http\Requests\Facilities\SaveFacilityRequest;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Facilities\FacilityDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FacilityController
{
    public function index(Property $property, string $kind, FacilityDirectory $directory): Response
    {
        return Inertia::render('settings/facilities/index', [
            'kind' => $kind, 'facilities' => $directory->list($property, FacilityKind::from($kind)), ...$directory->options($property),
        ]);
    }

    public function show(Property $property, Facility $facility, FacilityDirectory $directory): Response
    {
        return Inertia::render('settings/facilities/show', [
            'kind' => $facility->kind->value,
            'facility' => FacilityData::fromModel($facility->loadMissing(['chargeItem.transactionCode', 'chargeItem.taxes', 'sessions'])),
            ...$directory->options($property),
        ]);
    }

    public function store(SaveFacilityRequest $request, Property $property, string $kind, SaveFacility $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $facility = $save($actor, $property, FacilityKind::from($kind), $request->validated());

        return to_route($facility->kind->settingsRouteName().'.show', ['property' => $property, 'facility' => $facility]);
    }

    public function update(SaveFacilityRequest $request, Property $property, Facility $facility, SaveFacility $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $facility->kind, $request->validated(), $facility);

        return back();
    }

    public function active(Request $request, Property $property, Facility $facility, SetFacilityActive $set): RedirectResponse
    {
        $validated = $request->validate(['active' => ['required', 'boolean']]);
        /** @var User $actor */
        $actor = $request->user();
        $set($actor, $facility, (bool) $validated['active']);

        return back();
    }
}
