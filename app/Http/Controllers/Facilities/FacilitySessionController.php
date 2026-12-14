<?php

declare(strict_types=1);

namespace App\Http\Controllers\Facilities;

use App\Actions\Facilities\AddFacilitySessions;
use App\Actions\Facilities\DeleteFacilitySession;
use App\Actions\Facilities\SaveFacilitySession;
use App\Data\Facilities\FacilityData;
use App\Data\Facilities\FacilitySessionData;
use App\Enums\Facilities\FacilitySessionLength;
use App\Http\Requests\Facilities\AddFacilitySessionsRequest;
use App\Http\Requests\Facilities\FacilitySessionRequest;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class FacilitySessionController
{
    public function index(Property $property, Facility $facility): Response
    {
        $facility->loadMissing([
            'chargeItem.transactionCode',
            'chargeItem.taxes',
            'sessions' => static fn ($sessions) => $sessions->where('property_id', $property->id)->ordered(),
        ]);

        return Inertia::render('settings/facilities/sessions', [
            'kind' => $facility->kind->value,
            'facility' => FacilityData::fromModel($facility),
            'sessions' => $facility->sessions->map(FacilitySessionData::fromModel(...))->all(),
            'sessionLengths' => FacilitySessionLength::options(),
            'currency' => $property->settings()->value('currency'),
        ]);
    }

    public function store(AddFacilitySessionsRequest $request, Property $property, Facility $facility, AddFacilitySessions $add): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $count = $add($actor, $facility, $request->sessionAttributes(), $request->length());

        return $this->saved($property, $facility, $count === 1 ? __('Session added.') : __(':count sessions added.', ['count' => $count]));
    }

    public function update(FacilitySessionRequest $request, Property $property, Facility $facility, FacilitySession $facilitySession, SaveFacilitySession $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $save($actor, $facility, $facilitySession, $request->sessionAttributes());

        return $this->saved($property, $facility, __('Session saved.'));
    }

    public function destroy(Request $request, Property $property, Facility $facility, FacilitySession $facilitySession, DeleteFacilitySession $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $delete($actor, $facility, $facilitySession);

        return $this->saved($property, $facility, __('Session deleted.'));
    }

    private function saved(Property $property, Facility $facility, string $message): RedirectResponse
    {
        Toast::success($message);

        return to_route($facility->kind->settingsRouteName().'.sessions.index', ['property' => $property, 'facility' => $facility]);
    }
}
