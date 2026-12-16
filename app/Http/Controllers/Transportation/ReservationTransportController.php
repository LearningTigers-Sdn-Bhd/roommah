<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\ClearTransportLeg;
use App\Actions\Transportation\SetTransportLeg;
use App\Actions\Transportation\SetTransportLegs;
use App\Enums\Transportation\TransportChargeType;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transportation\TransportLegRequest;
use App\Http\Requests\Transportation\TransportLegsRequest;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Transportation\ReservationTransport;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ReservationTransportController extends Controller
{
    public function show(Property $property, Reservation $reservation, ReservationTransport $transport): Response
    {
        $units = $transport->units($reservation);

        return Inertia::render('reservations/transport', [
            'reservationId' => $reservation->id,
            'reference' => $reservation->reference,
            'units' => $units,
            'sailings' => $transport->sailings($property, $units),
            'rows' => $transport->rows($reservation),
            'routes' => $transport->routes($property),
            'departures' => $transport->departures($property),
            'modes' => Transportation::modes($property),
            'chargeTypes' => [
                TransportMode::Boat->value => TransportChargeType::options(TransportMode::Boat),
                TransportMode::Road->value => TransportChargeType::options(TransportMode::Road),
            ],
        ]);
    }

    public function set(TransportLegRequest $request, Property $property, Reservation $reservation, ReservationUnit $unit, SetTransportLeg $set): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $result = $set($actor, $unit, $request->legData());

        $result->oldChargePosted
            ? Toast::warning(__('The old charge is already posted. Reverse it on the folio if needed.'))
            : Toast::success(__('Transport saved.'));

        return to_route('reservations.transport', ['property' => $property->code, 'reservation' => $reservation->id]);
    }

    public function setMany(TransportLegsRequest $request, Property $property, Reservation $reservation, SetTransportLegs $set): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $posted = $set($actor, $reservation, $request->changes());
        $posted ? Toast::warning(__('An old fare is posted. Reverse it on the folio if needed.')) : Toast::success(__('Transport saved.'));

        return to_route('reservations.transport', ['property' => $property->code, 'reservation' => $reservation->id]);
    }

    public function clear(Request $request, Property $property, Reservation $reservation, ReservationUnit $unit, string $mode, string $direction, ClearTransportLeg $clear): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $part = max(1, (int) $request->query('part', '1'));

        $postedKept = $clear($actor, $unit, TransportMode::from($mode), TransportDirection::from($direction), $part);

        $postedKept
            ? Toast::warning(__('The old charge is already posted. Reverse it on the folio if needed.'))
            : Toast::success(__('Transport removed.'));

        return to_route('reservations.transport', ['property' => $property->code, 'reservation' => $reservation->id]);
    }
}
