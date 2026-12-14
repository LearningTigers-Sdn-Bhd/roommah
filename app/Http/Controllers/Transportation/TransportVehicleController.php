<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\SaveTransportVehicle;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportVehicleRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportVehicle;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TransportVehicleController extends Controller
{
    public function index(Property $property): Response
    {
        $modes = Transportation::modes($property);

        return Inertia::render('settings/transportation/vehicles', [
            'vehicles' => array_values(TransportVehicle::query()->where('property_id', $property->id)
                ->whereIn('mode', array_map(static fn (TransportMode $mode): string => $mode->value, $modes))
                ->orderBy('mode')->orderBy('name')->get()
                ->map(TransportVehicleData::fromModel(...))->all()),
            'modes' => $modes,
        ]);
    }

    public function store(TransportVehicleRequest $request, Property $property, SaveTransportVehicle $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->attributesToSave(), $request->mode());
        Toast::success(__('Vehicle added.'));

        return to_route('settings.transportation.vehicles.index', ['property' => $property->code]);
    }

    public function update(TransportVehicleRequest $request, Property $property, TransportVehicle $transportVehicle, SaveTransportVehicle $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->attributesToSave($transportVehicle->active), null, $transportVehicle);
        Toast::success($transportVehicle->refresh()->active ? __(':name saved.', ['name' => $transportVehicle->name]) : __(':name is unavailable.', ['name' => $transportVehicle->name]));

        return to_route('settings.transportation.vehicles.index', ['property' => $property->code]);
    }
}
