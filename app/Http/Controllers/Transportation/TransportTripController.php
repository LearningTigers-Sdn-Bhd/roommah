<?php

declare(strict_types=1);

namespace App\Http\Controllers\Transportation;

use App\Actions\Transportation\UpdateTransportTrip;
use App\Enums\Transportation\TransportMode;
use App\Http\Requests\Transportation\TransportTripRequest;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

final class TransportTripController
{
    public function boat(TransportTripRequest $request, Property $property, int $leg, UpdateTransportTrip $update): RedirectResponse
    {
        return $this->save($request, $property, $leg, $update, TransportMode::Boat);
    }

    public function road(TransportTripRequest $request, Property $property, int $leg, UpdateTransportTrip $update): RedirectResponse
    {
        return $this->save($request, $property, $leg, $update, TransportMode::Road);
    }

    private function save(TransportTripRequest $request, Property $property, int $leg, UpdateTransportTrip $update, TransportMode $mode): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $update($actor, $property, $leg, $request->validated(), $mode);

        return back();
    }
}
