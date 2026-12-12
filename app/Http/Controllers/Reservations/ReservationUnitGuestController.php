<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reservations;

use App\Actions\Reservations\AttachGuest;
use App\Actions\Reservations\DetachGuest;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\ReservationRefusals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Attaches and detaches occupants on an open reservation unit.
 */
final class ReservationUnitGuestController extends Controller
{
    public function attach(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        AttachGuest $attachGuest,
        ReservationRefusals $refusals,
    ): RedirectResponse {
        $validated = $request->validate(['guest_id' => ['required', 'integer', 'min:1']]);
        $guest = Guest::query()->where('property_id', $property->id)->find((int) $validated['guest_id']);

        if ($guest === null) {
            return back()->withErrors(['guest_id' => __('This guest cannot be found.')]);
        }

        /** @var User $user */
        $user = $request->user();
        $result = $attachGuest($user, $unit, $guest);

        if ($result->isRefused()) {
            return back()->withErrors($refusals->errors((string) $result->refusal));
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }

    public function detach(
        Request $request,
        Property $property,
        Reservation $reservation,
        ReservationUnit $unit,
        int $guestId,
        DetachGuest $detachGuest,
    ): RedirectResponse {
        $guest = Guest::query()->where('property_id', $property->id)->findOrFail($guestId);
        /** @var User $user */
        $user = $request->user();

        try {
            $detachGuest($user, $unit, $guest);
        } catch (ActionRefused $refused) {
            return back()->withErrors(['form' => $refused->getMessage()]);
        }

        return to_route('reservations.show', ['property' => $property, 'reservation' => $reservation]);
    }
}
