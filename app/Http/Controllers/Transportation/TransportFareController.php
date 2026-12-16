<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\CreateTransportFare;
use App\Actions\Transportation\UpdateTransportFare;
use App\Data\Catalogues\TaxOptionData;
use App\Data\Property\PropertyAgeGroupData;
use App\Data\Transportation\TransportFareData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportFareRequest;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\Transportation\TransportRoute;
use App\Models\User;
use App\Services\Transportation\TransportFares;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TransportFareController extends Controller
{
    public function index(Property $property, TransportFares $fares): Response
    {
        $routes = TransportRoute::query()->where('property_id', $property->id)->where('active', true)->get(['per_person_charge_item_id', 'private_charge_item_id']);

        return Inertia::render('settings/transportation/fares', [
            'taxOptions' => $property->taxes()->orderBy('name')->get()->map(TaxOptionData::fromTax(...))->all(),
            'ageGroups' => $property->ageGroups()->orderBy('min_age')->get()->map(PropertyAgeGroupData::fromAgeGroup(...))->all(),
            'fares' => array_values($fares->query($property)->with(['transactionCode', 'taxes', 'childPrices.ageGroup'])->ordered()->get()->map(
                fn (ChargeItem $item): TransportFareData => TransportFareData::fromItem(
                    $item,
                    $routes->filter(fn (TransportRoute $route): bool => $route->per_person_charge_item_id === $item->id || $route->private_charge_item_id === $item->id)->count(),
                ),
            )->all()),
        ]);
    }

    public function store(TransportFareRequest $request, Property $property, CreateTransportFare $create): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $create($property, $actor, $request->chargeItemAttributes());
        Toast::success(__('Fare added.'));

        return back();
    }

    public function update(TransportFareRequest $request, Property $property, ChargeItem $chargeItem, UpdateTransportFare $update, TransportFares $fares): RedirectResponse
    {
        abort_unless($fares->query($property)->whereKey($chargeItem->id)->exists(), 404);

        /** @var User $actor */
        $actor = $request->user();

        $update($actor, $chargeItem, $request->chargeItemAttributes($chargeItem));
        Toast::success(__('Fare saved.'));

        return back();
    }
}
