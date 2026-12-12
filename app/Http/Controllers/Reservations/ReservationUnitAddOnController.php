<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\AddUnitAddOn;
use App\Actions\Reservations\RemoveUnitAddOn;
use App\Data\Reservations\NewAddOnData;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\AddUnitAddOnRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\User;
use App\Services\Reservations\ReservationRefusals;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Adds and removes scheduled add-ons on an open reservation unit.
 */
final class ReservationUnitAddOnController extends Controller
{
    public function store(
        AddUnitAddOnRequest $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        AddUnitAddOn $addUnitAddOn,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $result = $addUnitAddOn($user, $unit, new NewAddOnData(
            chargeItemId: (int) $validated['charge_item_id'],
            quantity: isset($validated['quantity']) ? (int) $validated['quantity'] : null,
            unitAmount: $validated['unit_amount'] ?? null,
            serviceDate: isset($validated['service_date']) ? CarbonImmutable::parse((string) $validated['service_date']) : null,
        ));

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal));
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function destroy(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        UnitAddOn $addOn,
        RemoveUnitAddOn $removeUnitAddOn,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $removeUnitAddOn($user, $unit, $addOn);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
