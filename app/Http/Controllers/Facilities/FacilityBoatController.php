<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\DeleteFacilityBoat;
use App\Actions\Facilities\SaveFacilityBoat;
use App\Data\Facilities\FacilityBoatData;
use App\Http\Requests\Facilities\FacilityBoatRequest;
use App\Models\Facilities\FacilityBoat;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FacilityBoatController
{
    public function index(Property $property): Response
    {
        return Inertia::render('settings/activities/boats', [
            'boats' => FacilityBoat::query()->whereBelongsTo($property)->orderBy('name')->orderBy('id')->get()
                ->map(FacilityBoatData::fromModel(...))->all(),
        ]);
    }

    public function store(FacilityBoatRequest $request, Property $property, SaveFacilityBoat $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->attributesToSave());
        Toast::success(__('Boat added.'));

        return to_route('settings.activities.boats.index', ['property' => $property]);
    }

    public function update(FacilityBoatRequest $request, Property $property, FacilityBoat $facilityBoat, SaveFacilityBoat $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $boat = $save($actor, $property, $request->attributesToSave(), $facilityBoat);
        Toast::success(match (true) {
            ! $boat->wasChanged('active') => __('Boat saved.'),
            $boat->active => __(':name is available.', ['name' => $boat->name]),
            default => __(':name is unavailable.', ['name' => $boat->name]),
        });

        return to_route('settings.activities.boats.index', ['property' => $property]);
    }

    public function destroy(Request $request, Property $property, FacilityBoat $facilityBoat, DeleteFacilityBoat $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $delete($actor, $facilityBoat);
        Toast::success(__(':name deleted.', ['name' => $facilityBoat->name]));

        return to_route('settings.activities.boats.index', ['property' => $property]);
    }
}
