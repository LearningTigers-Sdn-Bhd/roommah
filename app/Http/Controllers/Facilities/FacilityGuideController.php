<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\DeleteFacilityGuide;
use App\Actions\Facilities\SaveFacilityGuide;
use App\Data\Facilities\FacilityGuideData;
use App\Http\Requests\Facilities\FacilityGuideRequest;
use App\Models\Facilities\FacilityGuide;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FacilityGuideController
{
    public function index(Property $property): Response
    {
        return Inertia::render('settings/activities/guides', [
            'guides' => FacilityGuide::query()->whereBelongsTo($property)->orderBy('name')->orderBy('id')->get()
                ->map(FacilityGuideData::fromModel(...))->all(),
        ]);
    }

    public function store(FacilityGuideRequest $request, Property $property, SaveFacilityGuide $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $property, $request->attributesToSave());
        Toast::success(__('Guide added.'));

        return to_route('settings.activities.guides.index', ['property' => $property]);
    }

    public function update(FacilityGuideRequest $request, Property $property, FacilityGuide $facilityGuide, SaveFacilityGuide $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $guide = $save($actor, $property, $request->attributesToSave(), $facilityGuide);
        Toast::success(match (true) {
            ! $guide->wasChanged('active') => __('Guide saved.'),
            $guide->active => __(':name is available.', ['name' => $guide->name]),
            default => __(':name is unavailable.', ['name' => $guide->name]),
        });

        return to_route('settings.activities.guides.index', ['property' => $property]);
    }

    public function destroy(Request $request, Property $property, FacilityGuide $facilityGuide, DeleteFacilityGuide $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $delete($actor, $facilityGuide);
        Toast::success(__(':name deleted.', ['name' => $facilityGuide->name]));

        return to_route('settings.activities.guides.index', ['property' => $property]);
    }
}
