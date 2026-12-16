<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\DeleteTransportRoute;
use App\Actions\Transportation\SaveTransportRoute;
use App\Actions\Transportation\SetTransportRouteAvailable;
use App\Data\Transportation\TransportRouteData;
use App\Data\Transportation\TransportVehicleData;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportRouteRequest;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRoute;
use App\Models\Transportation\TransportVehicle;
use App\Models\User;
use App\Services\Transportation\TransportFares;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TransportRouteController extends Controller
{
    public function index(Property $property, TransportFares $fares): Response
    {
        $modes = Transportation::modes($property);

        return Inertia::render('settings/transportation/routes', [
            'routes' => array_values(TransportRoute::query()->where('property_id', $property->id)
                ->whereIn('mode', array_map(static fn (TransportMode $mode): string => $mode->value, $modes))
                ->orderBy('mode')->orderBy('name')->get()
                ->map(TransportRouteData::fromModel(...))->all()),
            'modes' => $modes,
            'vehicles' => $this->vehicles($property, $modes),
            'perPersonFares' => $this->options($fares, $property, ChargingUnit::PerGuest),
            'privateFares' => $this->options($fares, $property, ChargingUnit::PerItem),
        ]);
    }

    public function store(TransportRouteRequest $request, Property $property, SaveTransportRoute $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $route = $save($property, $actor, $request->attributesToSave(), $request->mode());
        Toast::success(__('Route added.'));

        return to_route('settings.transportation.routes.show', ['property' => $property->code, 'transportRoute' => $route->id]);
    }

    public function show(Property $property, TransportRoute $transportRoute, TransportFares $fares): Response
    {
        return Inertia::render('settings/transportation/route', [
            'route' => TransportRouteData::fromModel($transportRoute),
            'vehicles' => $this->vehicles($property, [$transportRoute->mode]),
            'perPersonFares' => $this->options($fares, $property, ChargingUnit::PerGuest),
            'privateFares' => $this->options($fares, $property, ChargingUnit::PerItem),
        ]);
    }

    public function update(TransportRouteRequest $request, Property $property, TransportRoute $transportRoute, SaveTransportRoute $save): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $save($property, $actor, $request->attributesToSave(), null, $transportRoute);
        Toast::success(__('Route saved.'));

        return to_route('settings.transportation.routes.show', ['property' => $property->code, 'transportRoute' => $transportRoute->id]);
    }

    public function available(Request $request, Property $property, TransportRoute $transportRoute, SetTransportRouteAvailable $set): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $active = $request->boolean('active');

        $set($actor, $transportRoute, $active);
        Toast::success($active ? __(':name is available.', ['name' => $transportRoute->name]) : __(':name is unavailable.', ['name' => $transportRoute->name]));

        return back();
    }

    public function destroy(Request $request, Property $property, TransportRoute $transportRoute, DeleteTransportRoute $delete): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $delete($actor, $transportRoute);
        Toast::success(__('Route deleted.'));

        return to_route('settings.transportation.routes.index', ['property' => $property->code]);
    }

    /**
     * @param  list<TransportMode>  $modes
     * @return list<TransportVehicleData>
     */
    private function vehicles(Property $property, array $modes): array
    {
        return array_values(TransportVehicle::query()->where('property_id', $property->id)
            ->whereIn('mode', $modes)->where('active', true)->orderBy('name')->get()
            ->map(TransportVehicleData::fromModel(...))->all());
    }

    /**
     * @return list<array{id: int, name: string, price: string|null}>
     */
    private function options(TransportFares $fares, Property $property, ChargingUnit $unit): array
    {
        return array_map(
            static fn ($item): array => ['id' => $item->id, 'name' => $item->name, 'price' => $item->default_amount],
            $fares->options($property, $unit),
        );
    }
}
