<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\DeleteTransportCrewMember;
use App\Actions\Transportation\SaveTransportCrewMember;
use App\Data\Transportation\TransportCrewMemberData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportCrewRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TransportCrewController extends Controller
{
    public function index(Property $property): Response
    {
        return Inertia::render('settings/transportation/crew', [
            'crew' => array_values(TransportCrewMember::query()->where('property_id', $property->id)->orderBy('name')->get()->map(TransportCrewMemberData::fromModel(...))->all()),
        ]);
    }

    public function store(TransportCrewRequest $request, Property $property, SaveTransportCrewMember $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->attributesToSave());
        Toast::success(__('Crew member added.'));

        return to_route('settings.transportation.crew.index', ['property' => $property->code]);
    }

    public function update(TransportCrewRequest $request, Property $property, TransportCrewMember $transportCrewMember, SaveTransportCrewMember $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->attributesToSave($transportCrewMember->active), $transportCrewMember);
        Toast::success(__('Crew member saved.'));

        return to_route('settings.transportation.crew.index', ['property' => $property->code]);
    }

    public function destroy(Request $request, Property $property, TransportCrewMember $transportCrewMember, DeleteTransportCrewMember $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $delete($actor, $transportCrewMember);
        Toast::success(__('Crew member deleted.'));

        return to_route('settings.transportation.crew.index', ['property' => $property->code]);
    }
}
