<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\SaveReservationView;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reservations\SaveReservationViewRequest;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Manages property-scoped saved views for the reservation list.
 */
final class ReservationViewController extends Controller
{
    public function store(
        SaveReservationViewRequest $request,
        Property $property,
        SaveReservationView $saveView,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $saveView->create($user, $property, $request->validated());
        } catch (ActionRefused $refused) {
            return back()->withErrors(['name' => $refused->getMessage()]);
        }

        return to_route('reservations.index', ['property' => $property]);
    }

    public function update(
        SaveReservationViewRequest $request,
        Property $property,
        ReservationView $reservationView,
        SaveReservationView $saveView,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $saveView->update($user, $property, $reservationView, $request->validated());
        } catch (ActionRefused $refused) {
            return back()->withErrors(['name' => $refused->getMessage()]);
        }

        return to_route('reservations.index', ['property' => $property]);
    }

    public function destroy(
        Request $request,
        Property $property,
        ReservationView $reservationView,
        SaveReservationView $saveView,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        try {
            $saveView->delete($user, $property, $reservationView);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['view' => $refused->getMessage()]);
        }

        return to_route('reservations.index', ['property' => $property]);
    }
}
